<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 100)->unique()->comment('ID unik transaksi, contoh: ORD-20261102-001');
            $table->string('idempotency_key', 255)->unique()->nullable()->comment('Kunci idempotensi untuk mencegah duplikasi');
            $table->string('customer_name', 255)->nullable();
            $table->json('items')->comment('Daftar item yang dibeli');
            $table->string('payment_method', 20)->default('cash');
            $table->integer('cash_received')->default(0);
            $table->integer('total_price')->default(0);
            $table->integer('discount')->default(0);
            $table->integer('tax_amount')->default(0);
            $table->enum('status', ['QUEUED', 'PROCESSING', 'SUCCESS', 'FAILED'])->default('QUEUED')->comment('Status transaksi');
            $table->text('error_message')->nullable()->comment('Pesan error jika gagal');
            $table->integer('retry_count')->default(0)->comment('Jumlah kali retry');
            $table->timestamp('processed_at')->nullable()->comment('Waktu transaksi selesai diproses');
            $table->timestamps();

            $table->index('status');
            $table->index('transaction_id');
            $table->index('idempotency_key');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
