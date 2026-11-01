<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTransactionRequest extends FormRequest
{
    /**
     * The valid payment methods supported by the POS.
     */
    public const PAYMENT_METHODS = ['cash', 'qris'];

    /**
     * The flat member discount percentage applied when the loyalty discount is enabled.
     *
     * @var int
     */
    public const MEMBER_DISCOUNT_PERCENT = 10;

    /**
     * The PPN (VAT) percentage applied when tax is enabled.
     *
     * @var int
     */
    public const TAX_PERCENT = 11;

    public function rules(): array
    {
        return [
            'items' => 'required|array|min:1',
            'items.*.sku' => 'required|string|exists:products,sku',
            'items.*.quantity' => 'required|integer|min:1',
            'payment_method' => "required|in:".implode(',', self::PAYMENT_METHODS),
            'member_discount' => 'boolean',
            'apply_tax' => 'boolean',
            'cash_received' => 'required_if:payment_method,cash|nullable|integer|min:1',
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.sku.exists' => 'Salah satu SKU tidak ditemukan di katalog produk.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
            'cash_received.required_if' => 'Jumlah uang tunai yang diterima wajib diisi untuk metode tunai.',
            'cash_received.integer' => 'Jumlah uang tunai harus berupa bilangan bulat.',
            'cash_received.min' => 'Jumlah uang tunai tidak valid.',
        ];
    }
}
