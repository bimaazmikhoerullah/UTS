<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'sku',
        'name',
        'category_id',
        'unit_id',
        'barcode',
        'description',
        'harga',
        'harga_grosir',
        'stock',
        'minimum_stock',
        'cost',
    ];

    protected $casts = [
        'stock' => 'integer',
        'harga' => 'integer',
        'harga_grosir' => 'integer',
        'minimum_stock' => 'integer',
        'cost' => 'integer',
        'min_qty_grosir' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function scopeActive($query)
    {
        return $query->where('stock', '>', 0);
    }
}
