<?php

return [
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'vhost' => env('RABBITMQ_VHOST', '/'),

    // Exchange utama untuk semua event transaksi
    'exchange' => env('RABBITMQ_EXCHANGE', 'orders.events'),
    'exchange_type' => env('RABBITMQ_EXCHANGE_TYPE', 'direct'),

    // Dead Letter Exchange
    'exchange_dlx' => env('RABBITMQ_EXCHANGE_DLX', 'orders.dlx'),

    // Queue untuk transaksi baru (durable)
    'queue_transactions' => env('RABBITMQ_QUEUE_TRANSACTIONS', 'orders.transactions'),

    // Queue untuk retry dengan exponential backoff (durable)
    'queue_retry' => env('RABBITMQ_QUEUE_RETRY', 'orders.retry'),

    // Dead Letter Queue (durable)
    'queue_dlq' => env('RABBITMQ_QUEUE_DLQ', 'orders.dlq'),

    // Routing keys
    'routing_key_transaction' => env('RABBITMQ_ROUTING_KEY_TRANSACTION', 'order.submit'),
    'routing_key_retry' => env('RABBITMQ_ROUTING_KEY_RETRY', 'order.retry'),
    'routing_key_dlq' => env('RABBITMQ_ROUTING_KEY_DLQ', 'order.dlq'),

    // Pengaturan retry
    'max_retries' => (int) env('RABBITMQ_MAX_RETRIES', 5),
    'initial_retry_delay_ms' => (int) env('RABBITMQ_INITIAL_RETRY_DELAY_MS', 60000), // 1 menit
    'max_retry_delay_ms' => (int) env('RABBITMQ_MAX_RETRY_DELAY_MS', 600000), // 10 menit

    // Prefetch count untuk consumer (fair dispatch)
    'prefetch_count' => (int) env('RABBITMQ_PREFETCH_COUNT', 1),

    // Publisher confirms
    'publisher_confirms' => true,
];
