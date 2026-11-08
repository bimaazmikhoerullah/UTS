<?php

namespace App\Messaging;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

class TransactionConsumer
{
    protected $connection = null;

    protected $channel = null;

    protected $config = [];

    public function __construct()
    {
        $this->config = config('rabbitmq');
    }

    public function run(): void
    {
        $this->connect();

        $c = $this->config;

        Log::info('Transaction Consumer mulai polling queue: '.$c['queue_transactions']);

        $pollCount = 0;

        while (true) {
            try {
                $pollCount++;
                if ($pollCount % 120 === 0) {
                    Log::info('Consumer still polling...', ['poll_count' => $pollCount]);
                }

                // Gunakan basic_get untuk polling (lebih andal dari basic_consume dalam beberapa environment)
                $msg = $this->channel->basic_get($c['queue_transactions'], false); // noAck = false

                if ($msg) {
                    Log::info('Consumer received message via basic_get', [
                        'delivery_tag' => $msg->delivery_info['delivery_tag'] ?? 'unknown',
                        'body_length' => strlen($msg->getBody()),
                    ]);
                    $this->processMessage($msg);
                } else {
                    // Tidak ada pesan, tunggu sebentar sebelum polling ulang
                    usleep(500000); // 0.5 detik
                }
            } catch (\Throwable $e) {
                Log::error('Consumer error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
                sleep(5);
                $this->reconnect();
            }
        }
    }

    protected function connect(): void
    {
        $c = $this->config;
        $this->connection = new AMQPStreamConnection(
            $c['host'],
            $c['port'],
            $c['user'],
            $c['password'],
            $c['vhost']
        );
        $this->channel = $this->connection->channel();

        // Declare infrastructure (pastikan queue dan exchange ada)
        $this->channel->exchange_declare(
            $c['exchange'],
            $c['exchange_type'],
            false, true, false
        );

        $this->channel->exchange_declare(
            $c['exchange_dlx'],
            'direct',
            false, true, false
        );

        // Declare queue utama untuk transaksi (durable)
        // DLX arguments diatur melalui RabbitMQ policy, bukan via queue_declare args
        $this->channel->queue_declare(
            $c['queue_transactions'],
            false, true, false, false, false,
            []
        );

        $this->channel->queue_bind(
            $c['queue_transactions'],
            $c['exchange'],
            $c['routing_key_transaction']
        );

        // Declare retry queue (durable)
        $this->channel->queue_declare(
            $c['queue_retry'],
            false, true, false, false, false,
            []
        );

        // Declare DLQ (durable)
        $this->channel->queue_declare(
            $c['queue_dlq'],
            false, true, false, false, false,
            []
        );

        $this->channel->queue_bind(
            $c['queue_dlq'],
            $c['exchange_dlx'],
            $c['routing_key_dlq']
        );

        // Bind retry queue ke DLX (untuk menerima pesan yang di-nack dari queue utama)
        $this->channel->queue_bind(
            $c['queue_retry'],
            $c['exchange_dlx'],
            $c['routing_key_retry']
        );
    }

    protected function reconnect(): void
    {
        try {
            if ($this->channel && $this->channel->is_open()) {
                $this->channel->close();
            }
        } catch (\Throwable $e) {
            // Abaikan
        }
        try {
            if ($this->connection && $this->connection->isConnected()) {
                $this->connection->close();
            }
        } catch (\Throwable $e) {
            // Abaikan
        }

        sleep(5);
        $this->connect();
    }

    protected function processMessage(AMQPMessage $msg): void
    {
        $deliveryTag = $msg->delivery_info['delivery_tag'] ?? 0;

        $body = json_decode($msg->getBody(), true);

        if (! $body || ! isset($body['transaction_id'])) {
            Log::warning('Pesan transaksi tidak valid, diack tanpa pemrosesan.', [
                'body' => $msg->getBody(),
            ]);
            $msg->ack();

            return;
        }

        $transactionId = $body['transaction_id'];

        // Ambil retry_count dari database Order (lebih reliable dari x-death header)
        $existingOrder = Order::where('transaction_id', $transactionId)->first();
        $dbRetryCount = $existingOrder ? (int) $existingOrder->retry_count : 0;
        $retryCount = $dbRetryCount + 1;

        Log::info('Memproses pesan transaksi.', [
            'transaction_id' => $transactionId,
            'retry_count' => $retryCount,
            'delivery_tag' => $deliveryTag,
        ]);

        try {
            // Cek idempotency: apakah transaksi sudah diproses sebelumnya?
            $existing = Order::where('transaction_id', $transactionId)
                ->where('status', Order::STATUS_SUCCESS)
                ->first();

            if ($existing) {
                Log::info('Transaksi sudah diproses sebelumnya, melewati (idempotency).', [
                    'transaction_id' => $transactionId,
                ]);
                $msg->ack();

                return;
            }

            $order = $existingOrder;

            if (! $order) {
                // Buat order baru jika belum ada
                $order = Order::createQueued([
                    'transaction_id' => $transactionId,
                    'idempotency_key' => $body['idempotency_key'] ?? null,
                    'customer_name' => $body['customer_name'] ?? null,
                    'items' => $body['items'] ?? [],
                    'payment_method' => $body['payment_method'] ?? 'cash',
                    'cash_received' => (int) ($body['cash_received'] ?? 0),
                    'total_price' => (int) ($body['total_price'] ?? 0),
                    'discount' => (int) ($body['discount'] ?? 0),
                    'tax_amount' => (int) ($body['tax_amount'] ?? 0),
                ]);
            }

            $order->markProcessing();

            // Proses transaksi: kurangi stok produk
            DB::transaction(function () use ($order, $body) {
                foreach ($body['items'] as $item) {
                    $sku = $item['sku'] ?? null;
                    $quantity = (int) ($item['quantity'] ?? 0);

                    if (! $sku || $quantity <= 0) {
                        throw new RuntimeException('Item tidak valid: '.json_encode($item));
                    }

                    $product = Product::where('sku', $sku)->lockForUpdate()->first();

                    if (! $product) {
                        throw new RuntimeException("Produk tidak ditemukan: {$sku}");
                    }

                    if ((int) $product->stock < $quantity) {
                        throw new RuntimeException("Stok tidak cukup untuk {$sku}: tersedia ".$product->stock.", diminta {$quantity}");
                    }

                    $product->decrement('stock', $quantity);
                }

                // Hitung total jika belum ada
                $totalPrice = (int) ($body['total_price'] ?? 0);
                if ($totalPrice <= 0) {
                    $totalPrice = 0;
                    foreach ($body['items'] as $item) {
                        $product = Product::where('sku', $item['sku'])->first();
                        if ($product) {
                            $totalPrice += (int) $product->harga * (int) ($item['quantity'] ?? 0);
                        }
                    }
                }

                $order->update([
                    'total_price' => $totalPrice,
                    'status' => Order::STATUS_SUCCESS,
                    'processed_at' => now(),
                ]);
            });

            // ACK hanya setelah DB berhasil commit
            $msg->ack();

            Log::info('Transaksi berhasil disimpan ke database dan ACK dikirim.', [
                'transaction_id' => $transactionId,
                'status' => Order::STATUS_SUCCESS,
            ]);

        } catch (\Throwable $e) {
            Log::error('Gagal memproses transaksi.', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
                'retry_count' => $retryCount,
            ]);

            $maxRetries = $c['max_retries'] ?? 5;

            if ($retryCount >= $maxRetries) {
                // Hapus pesan dari queue saat ini (orders.transactions)
                $msg->ack();

                // Publish ulang ke DLX dengan routing key DLQ agar masuk ke orders.dlq
                try {
                    $this->channel->basic_publish(
                        new AMQPMessage(
                            json_encode($body, JSON_THROW_ON_ERROR),
                            [
                                'content_type' => 'application/json',
                                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                                'message_id' => $msg->get_property('message_id') ?? $transactionId,
                                'type' => 'OrderFailed',
                                'timestamp' => time(),
                            ]
                        ),
                        $c['exchange_dlx'],
                        $c['routing_key_dlq'], // order.dlq
                        mandatory: false,
                        immediate: false
                    );
                } catch (\Throwable $publishE) {
                    Log::error('Gagal publish ke DLQ: '.$publishE->getMessage());
                }

                // Tandai order sebagai FAILED
                try {
                    Order::where('transaction_id', $transactionId)
                        ->update([
                            'status' => Order::STATUS_FAILED,
                            'error_message' => $e->getMessage(),
                            'retry_count' => $retryCount,
                            'processed_at' => now(),
                        ]);
                } catch (\Throwable $dbE) {
                    Log::warning('Tidak dapat update order ke FAILED (DB mungkin down): '.$dbE->getMessage());
                }

                Log::warning('Transaksi gagal setelah max retry, dipindahkan ke DLQ.', [
                    'transaction_id' => $transactionId,
                    'retry_count' => $retryCount,
                ]);
            } else {
                // NACK tanpa requeue, biarkan DLX memindahkan ke retry queue
                // Retry queue memiliki x-message-ttl dan x-dead-letter-exchange kembali ke exchange utama
                $msg->nack(false, false);

                // Update retry count di order (best effort, tidak boleh gagalkan consumer jika DB mati)
                try {
                    Order::where('transaction_id', $transactionId)
                        ->increment('retry_count');
                } catch (\Throwable $e) {
                    Log::warning('Tidak dapat update retry_count (DB mungkin down): '.$e->getMessage());
                }

                Log::warning('Transaksi gagal, akan dicoba ulang melalui retry queue.', [
                    'transaction_id' => $transactionId,
                    'retry_count' => $retryCount,
                    'max_retries' => $maxRetries,
                ]);
            }
        }
    }

    public function __destruct()
    {
        try {
            if ($this->channel && $this->channel->is_open()) {
                $this->channel->close();
            }
        } catch (\Throwable $e) {
            // Abaikan
        }
        try {
            if ($this->connection && $this->connection->isConnected()) {
                $this->connection->close();
            }
        } catch (\Throwable $e) {
            // Abaikan
        }
    }
}
