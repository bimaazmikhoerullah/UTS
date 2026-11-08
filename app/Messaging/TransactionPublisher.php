<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TransactionPublisher
{
    protected RabbitPublisher $publisher;

    public function __construct(RabbitPublisher $publisher)
    {
        $this->publisher = $publisher;
    }

    /**
     * Publish pesan transaksi baru ke RabbitMQ.
     *
     * @return array {success: bool, messageId: string|null, error: string|null}
     */
    public function publishTransaction(array $transactionData): array
    {
        $messageId = $transactionData['message_id'] ?? (string) Str::uuid();
        $routingKey = config('rabbitmq.routing_key_transaction', 'order.submit');

        try {
            $this->publisher->publish(
                routingKey: $routingKey,
                data: $transactionData,
                messageId: $messageId,
                type: 'OrderSubmitted',
                persistent: true,
            );

            return [
                'success' => true,
                'messageId' => $messageId,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::error('Gagal publish transaksi ke RabbitMQ.', [
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'messageId' => $messageId,
                'error' => $e->getMessage(),
            ];
        }
    }
}
