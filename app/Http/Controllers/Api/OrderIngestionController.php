<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Messaging\TransactionPublisher;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class OrderIngestionController extends Controller
{
    protected TransactionPublisher $publisher;

    public function __construct(TransactionPublisher $publisher)
    {
        $this->publisher = $publisher;
    }

    /**
     * Terima transaksi pembelian dari website.
     *
     * Endpoint ini dirancang untuk tetap dapat menerima transaksi
     * meskipun database utama sedang down. Transaksi akan diantrekan
     * ke RabbitMQ dan diproses secara asynchronous oleh consumer.
     */
    public function store(Request $request): JsonResponse
    {
        // Validasi format dasar (TANPA bergantung pada database untuk exists check)
        $validated = $request->validate([
            'idempotency_key' => 'required|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.sku' => 'required|string|max:20',
            'items.*.quantity' => 'required|integer|min:1',
            'payment_method' => 'required|in:cash,qris',
            'cash_received' => 'required_if:payment_method,cash|nullable|integer|min:0',
        ]);

        $transactionId = 'ORD-'.date('Ymd').'-'.str_pad(random_int(1, 999), 3, '0', STR_PAD_LEFT);

        // Hitung total price dari items (jika harga tersedia, otherwise akan dihitung oleh consumer)
        $totalPrice = 0;
        foreach ($validated['items'] as $item) {
            // Total price akan dihitung ulang oleh consumer berdasarkan harga produk terbaru
            $totalPrice += 0; // Akan dihitung oleh consumer
        }

        $transactionData = [
            'transaction_id' => $transactionId,
            'message_id' => (string) Str::uuid(),
            'idempotency_key' => $validated['idempotency_key'],
            'customer_name' => $validated['customer_name'] ?? null,
            'items' => $validated['items'],
            'payment_method' => $validated['payment_method'],
            'cash_received' => (int) ($validated['cash_received'] ?? 0),
            'total_price' => $totalPrice,
            'discount' => 0,
            'tax_amount' => 0,
            'received_at' => now()->toIso8601String(),
        ];

        // Coba simpan ke database dengan status QUEUED (jika DB tersedia)
        $dbSaved = false;
        try {
            $existing = Order::where('idempotency_key', $validated['idempotency_key'])->first();
            if ($existing) {
                return response()->json([
                    'status' => 'duplicate',
                    'transaction_id' => $existing->transaction_id,
                    'message' => 'Transaksi dengan idempotency key ini sudah diterima sebelumnya.',
                    'status_url' => '/api/v1/orders/'.$existing->transaction_id.'/status',
                    'received_at' => $existing->created_at->toIso8601String(),
                ], 409);
            }

            $order = Order::createQueued([
                'transaction_id' => $transactionId,
                'idempotency_key' => $validated['idempotency_key'],
                'customer_name' => $validated['customer_name'] ?? null,
                'items' => $validated['items'],
                'payment_method' => $validated['payment_method'],
                'cash_received' => (int) ($validated['cash_received'] ?? 0),
                'total_price' => $totalPrice,
            ]);
            $dbSaved = true;
        } catch (\Throwable $e) {
            // Database tidak tersedia, lanjutkan publish ke RabbitMQ tanpa simpan ke DB
            Log::warning('Database tidak tersedia, transaksi hanya akan diantrekan ke RabbitMQ.', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);
        }

        // Publish ke RabbitMQ dengan publisher confirms
        $publishResult = $this->publisher->publishTransaction($transactionData);

        if (! $publishResult['success']) {
            // Jika RabbitMQ juga gagal, transaksi benar-benar hilang
            // Ini adalah batas jaminan sistem (tidak ada zero data loss tanpa RabbitMQ)
            Log::error('RabbitMQ tidak tersedia, transaksi tidak dapat diantrekan.', [
                'transaction_id' => $transactionId,
                'error' => $publishResult['error'],
            ]);

            return response()->json([
                'error' => 'service_unavailable',
                'message' => 'Sistem antrean tidak tersedia saat ini. Transaksi tidak dapat diterima.',
                'transaction_id' => $transactionId,
                'retry_after' => 30,
            ], Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'application/problem+json']);
        }

        // Setelah pesan dikonfirmasi oleh RabbitMQ, kembalikan transaction_id dan status QUEUED
        Log::info('Transaksi berhasil diantrekan ke RabbitMQ.', [
            'transaction_id' => $transactionId,
            'message_id' => $publishResult['messageId'],
            'db_saved' => $dbSaved,
        ]);

        return response()->json([
            'status' => 'QUEUED',
            'transaction_id' => $transactionId,
            'message' => 'Transaksi telah diterima dan akan diproses secara asynchronous.',
            'status_url' => '/api/v1/orders/'.$transactionId.'/status',
            'received_at' => $transactionData['received_at'],
            'db_saved' => $dbSaved,
        ], Response::HTTP_ACCEPTED, ['Content-Type' => 'application/json']);
    }

    /**
     * Cek status transaksi.
     */
    public function showStatus(string $transactionId): JsonResponse
    {
        $order = Order::where('transaction_id', $transactionId)->first();

        if (! $order) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Transaction Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => "Transaksi dengan transaction_id {$transactionId} tidak ditemukan.",
                'instance' => request()->fullUrl(),
            ], Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/problem+json']);
        }

        return response()->json([
            'transaction_id' => $order->transaction_id,
            'status' => $order->status,
            'customer_name' => $order->customer_name,
            'items' => $order->items,
            'payment_method' => $order->payment_method,
            'total_price' => $order->total_price,
            'discount' => $order->discount,
            'tax_amount' => $order->tax_amount,
            'retry_count' => $order->retry_count,
            'error_message' => $order->error_message,
            'created_at' => $order->created_at->toIso8601String(),
            'processed_at' => $order->processed_at?->toIso8601String(),
            'updated_at' => $order->updated_at->toIso8601String(),
        ]);
    }
}
