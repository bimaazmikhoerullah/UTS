<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_transactions', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('cash')->after('items');
            $table->integer('payment_amount')->default(0)->after('payment_method');
            $table->integer('change_amount')->default(0)->after('payment_amount');
            $table->integer('discount')->default(0)->after('change_amount');
            $table->integer('tax_amount')->default(0)->after('discount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method',
                'payment_amount',
                'change_amount',
                'discount',
                'tax_amount',
            ]);
        });
    }
};
