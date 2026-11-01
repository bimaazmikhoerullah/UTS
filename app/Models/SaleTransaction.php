<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleTransaction extends Model
{
    protected $table = 'sales_transactions';

    protected $fillable = [
        'transaction_id',
        'total_price',
        'items',
        'payment_method',
        'payment_amount',
        'change_amount',
        'discount',
        'tax_amount',
    ];

    protected $casts = [
        'items' => 'array',
        'total_price' => 'integer',
        'payment_amount' => 'integer',
        'change_amount' => 'integer',
        'discount' => 'integer',
        'tax_amount' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
