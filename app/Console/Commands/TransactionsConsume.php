<?php

namespace App\Console\Commands;

use App\Messaging\TransactionConsumer;
use Illuminate\Console\Command;

class TransactionsConsume extends Command
{
    protected $signature = 'transactions:consume {--d : Run as daemon (continuous)}';

    protected $description = 'Jalankan consumer RabbitMQ untuk memproses transaksi pembelian';

    public function handle(): int
    {
        $this->info('Transaction Consumer dimulai...');
        $this->info('Queue: '.config('rabbitmq.queue_transactions'));
        $this->info('Tekan Ctrl+C untuk berhenti.');

        $consumer = app(TransactionConsumer::class);
        $consumer->run();

        return Command::SUCCESS;
    }
}
