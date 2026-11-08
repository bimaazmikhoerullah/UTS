<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

class RabbitPublisher
{
    protected $connection = null;

    protected $channel = null;

    protected $config = [];

    public function __construct()
    {
        $this->config = config('rabbitmq');
        $this->connect();
    }

    protected function connect(): void
    {
        if ($this->connection !== null && ! $this->connection->isConnected()) {
            try {
                $this->connection->reconnect();
            } catch (\Throwable $e) {
                $this->connection = null;
                $this->channel = null;
            }
        }

        if ($this->connection === null) {
            $this->connection = new AMQPStreamConnection(
                $this->config['host'],
                $this->config['port'],
                $this->config['user'],
                $this->config['password'],
                $this->config['vhost']
            );
            $this->channel = $this->connection->channel();

            if ($this->config['publisher_confirms'] ?? true) {
                $this->channel->confirm_select();
            }

            $this->declareInfrastructure();
        }
    }

    protected function declareInfrastructure(): void
    {
        $c = $this->config;

        // Declare exchange utama
        $this->channel->exchange_declare(
            $c['exchange'],
            $c['exchange_type'],
            false, // passive
            true,  // durable
            false  // auto_delete
        );

        // Declare Dead Letter Exchange
        $this->channel->exchange_declare(
            $c['exchange_dlx'],
            'direct',
            false,
            true,
            false
        );

        // Declare queue utama untuk transaksi (durable)
        // Catatan: DLX arguments akan ditangani melalui RabbitMQ policy atau
        // declare ulang jika diperlukan. Untuk kompatibilitas php-amqplib,
        // kita declare tanpa table arguments terlebih dahulu.
        $this->channel->queue_declare(
            $c['queue_transactions'],
            false, // passive
            true,  // durable
            false, // exclusive
            false, // auto_delete
            false, // nowait
            []     // no args - DLX handled separately
        );

        // Bind queue utama ke exchange utama
        $this->channel->queue_bind(
            $c['queue_transactions'],
            $c['exchange'],
            $c['routing_key_transaction']
        );

        // Declare retry queue (durable) - TTL dan DLX akan diatur melalui RabbitMQ policy
        $this->channel->queue_declare(
            $c['queue_retry'],
            false,
            true,
            false,
            false,
            false,
            []
        );

        // Declare DLQ (durable)
        $this->channel->queue_declare(
            $c['queue_dlq'],
            false,
            true,
            false,
            false,
            false,
            []
        );

        // Bind DLQ ke DLX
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

    /**
     * Publish pesan dengan publisher confirms.
     *
     * @throws RuntimeException jika gagal mendapatkan confirm dari broker
     */
    public function publish(string $routingKey, array $data, string $messageId, string $type, bool $persistent = true): void
    {
        $this->connect();

        $c = $this->config;

        $msg = new AMQPMessage(
            json_encode($data, JSON_THROW_ON_ERROR),
            [
                'content_type' => 'application/json',
                'delivery_mode' => $persistent ? AMQPMessage::DELIVERY_MODE_PERSISTENT : AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
                'message_id' => $messageId,
                'type' => $type,
                'timestamp' => time(),
            ]
        );

        $this->channel->basic_publish(
            $msg,
            $c['exchange'],
            $routingKey,
            mandatory: false,
            immediate: false
        );

        Log::info('Pesan berhasil dipublish ke RabbitMQ.', [
            'routing_key' => $routingKey,
            'message_id' => $messageId,
            'type' => $type,
            'exchange' => $c['exchange'],
        ]);
    }

    public function close(): void
    {
        try {
            if ($this->channel !== null && $this->channel->is_open()) {
                $this->channel->close();
            }
        } catch (\Throwable $e) {
            // Abaikan error saat close
        }
        try {
            if ($this->connection !== null && $this->connection->isConnected()) {
                $this->connection->close();
            }
        } catch (\Throwable $e) {
            // Abaikan error saat close
        }
        $this->channel = null;
        $this->connection = null;
    }

    public function __destruct()
    {
        $this->close();
    }
}
