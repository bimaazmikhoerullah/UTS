<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('movement_type'); // 'in', 'out', 'adjustment', 'opname', 'purchase', 'sale'
            $table->integer('quantity_before');
            $table->integer('quantity_change'); // positive or negative
            $table->integer('quantity_after');
            $table->string('reference_type')->nullable(); // 'sale', 'purchase', 'adjustment', 'opname'
            $table->string('reference_id')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index('product_id');
            $table->index('movement_type');
            $table->index('reference_type', 'reference_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
