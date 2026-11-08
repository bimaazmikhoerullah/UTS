<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    protected $table = 'orders';

    protected $fillable = [
        'transaction_id',
        'idempotency_key',
        'customer_name',
        'items',
        'payment_method',
        'cash_received',
        'total_price',
        'discount',
        'tax_amount',
        'status',
        'error_message',
        'retry_count',
        'processed_at',
    ];

    protected $casts = [
        'items' => 'array',
        'cash_received' => 'integer',
        'total_price' => 'integer',
        'discount' => 'integer',
        'tax_amount' => 'integer',
        'retry_count' => 'integer',
        'status' => 'string',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    const STATUS_QUEUED = 'QUEUED';

    const STATUS_PROCESSING = 'PROCESSING';

    const STATUS_SUCCESS = 'SUCCESS';

    const STATUS_FAILED = 'FAILED';

    /**
     * Buat order baru dengan status QUEUED.
     */
    public static function createQueued(array $data): self
    {
        return static::create([
            'transaction_id' => $data['transaction_id'] ?? 'ORD-'.date('Ymd').'-'.str_pad(random_int(1, 999), 3, '0', STR_PAD_LEFT),
            'idempotency_key' => $data['idempotency_key'] ?? (string) Str::uuid(),
            'customer_name' => $data['customer_name'] ?? null,
            'items' => $data['items'] ?? [],
            'payment_method' => $data['payment_method'] ?? 'cash',
            'cash_received' => (int) ($data['cash_received'] ?? 0),
            'total_price' => (int) ($data['total_price'] ?? 0),
            'discount' => (int) ($data['discount'] ?? 0),
            'tax_amount' => (int) ($data['tax_amount'] ?? 0),
            'status' => self::STATUS_QUEUED,
            'retry_count' => 0,
        ]);
    }

    /**
     * Tandai order sebagai PROCESSING.
     */
    public function markProcessing(): self
    {
        $this->update(['status' => self::STATUS_PROCESSING]);

        return $this;
    }

    /**
     * Tandai order sebagai SUCCESS.
     */
    public function markSuccess(): self
    {
        $this->update([
            'status' => self::STATUS_SUCCESS,
            'processed_at' => now(),
        ]);

        return $this;
    }

    /**
     * Tandai order sebagai FAILED.
     */
    public function markFailed(?string $errorMessage = null): self
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $errorMessage,
            'processed_at' => now(),
        ]);

        return $this;
    }

    /**
     * Increment retry count.
     */
    public function incrementRetry(): self
    {
        $this->increment('retry_count');

        return $this;
    }
}
