<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('categories')->after('sku');
            $table->foreignId('unit_id')->nullable()->constrained('units')->after('category_id');
            $table->string('barcode')->nullable()->unique()->after('unit_id');
            $table->text('description')->nullable()->after('barcode');
            $table->integer('harga_grosir')->nullable()->after('harga');
            $table->integer('min_qty_grosir')->default(10)->after('harga_grosir');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropForeign(['unit_id']);
            $table->dropColumn(['category_id', 'unit_id', 'barcode', 'description', 'harga_grosir', 'min_qty_grosir']);
        });
    }
};
