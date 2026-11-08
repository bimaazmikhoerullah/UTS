<?php

namespace App\Http\Controllers\Api;

use App\Events\StokDisesuaikan;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Messaging\RabbitPublisher;
use App\Models\Outbox;
use App\Models\Product;
use App\Models\SaleTransaction;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TransaksiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'payment_method' => 'nullable|in:cash,qris',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $tz = config('app.timezone', 'UTC');

        $limit = max(1, min(100, (int) ($validated['limit'] ?? 20)));

        $query = SaleTransaction::query()
            ->when($validated['start_date'] ?? null, fn ($q) => $q->where('created_at', '>=', Carbon::parse($validated['start_date'], $tz)->startOfDay()))
            ->when($validated['end_date'] ?? null, fn ($q) => $q->where('created_at', '<=', Carbon::parse($validated['end_date'], $tz)->endOfDay()))
            ->when($validated['payment_method'] ?? null, fn ($q) => $q->where('payment_method', $validated['payment_method']))
            ->latest('created_at');

        $transactions = $query->limit($limit)->get();

        return response()->json([
            'data' => $transactions,
            'total' => $transactions->count(),
            'limit' => $limit,
            'filters' => [
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'payment_method' => $validated['payment_method'] ?? null,
            ],
        ]);
    }

    public function show(string $transactionId): JsonResponse
    {
        $transaction = SaleTransaction::where('transaction_id', $transactionId)->first();

        if (! $transaction) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Transaction Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => "Transaksi dengan transaction_id {$transactionId} tidak ditemukan.",
                'instance' => request()->fullUrl(),
            ], Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/problem+json']);
        }

        return response()->json($transaction);
    }

    public function createTransaction(StoreTransactionRequest $request): JsonResponse
    {
        $items = $request->validated('items');
        $paymentMethod = $request->input('payment_method');
        $memberDiscount = filter_var($request->input('member_discount', false), FILTER_VALIDATE_BOOL);
        $applyTax = filter_var($request->input('apply_tax', false), FILTER_VALIDATE_BOOL);
        $cashReceived = (int) $request->input('cash_received', 0);

        try {
            $result = DB::transaction(function () use ($items, $paymentMethod, $memberDiscount, $applyTax, $cashReceived) {
                $transactionId = (string) Str::uuid();
                $subtotal = 0;
                $resolvedItems = [];

                foreach ($items as $item) {
                    $product = Product::where('sku', $item['sku'])->lockForUpdate()->first();
                    $quantity = (int) $item['quantity'];

                    if ((int) $product->stock < $quantity) {
                        throw new \Exception("STOK_TIDAK_CUKUP: {$product->sku}");
                    }

                    $product->decrement('stock', $quantity);
                    $product->refresh();

                    $subtotal += (int) $product->harga * $quantity;
                    $resolvedItems[] = [
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'quantity' => $quantity,
                        'price' => (int) $product->harga,
                        'subtotal' => (int) $product->harga * $quantity,
                    ];

                    $event = new StokDisesuaikan(
                        sku: $product->sku,
                        perubahan: -$quantity,
                        alasan: 'penjualan',
                        stokSesudah: (int) $product->stock,
                        harga: (int) $product->harga,
                    );

                    Outbox::catat($event);

                    try {
                        app(RabbitPublisher::class)->publish(
                            routingKey: 'stok.penjualan',
                            data: $event->payload(),
                            messageId: $event->id,
                            type: 'StokDisesuaikan',
                        );
                    } catch (\Throwable $e) {
                        Log::warning('Gagal mempublikasikan event transaksi ke RabbitMQ.', [
                            'event' => $event->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                // Hitung diskon member (flat 10% dari subtotal).
                $discount = $memberDiscount
                    ? (int) floor($subtotal * StoreTransactionRequest::MEMBER_DISCOUNT_PERCENT / 100)
                    : 0;

                // Hitung PPN 11% dari (subtotal - diskon).
                $taxBase = max(0, $subtotal - $discount);
                $tax = $applyTax ? (int) floor($taxBase * StoreTransactionRequest::TAX_PERCENT / 100) : 0;

                // Total akhir yang harus dibayar pembeli.
                $totalPrice = $taxBase + $tax;

                // Validasi uang tunai: harus >= total (kembalian tidak boleh negatif).
                if ($paymentMethod === 'cash' && $cashReceived < $totalPrice) {
                    throw new \Exception("UANG_TIDAK_CUKUP: diterima Rp{$cashReceived}, total Rp{$totalPrice}");
                }

                $change = $paymentMethod === 'cash' ? $cashReceived - $totalPrice : 0;

                $transaction = SaleTransaction::create([
                    'transaction_id' => $transactionId,
                    'total_price' => $totalPrice,
                    'items' => $resolvedItems,
                    'payment_method' => $paymentMethod,
                    'payment_amount' => $totalPrice,
                    'change_amount' => $change,
                    'discount' => $discount,
                    'tax_amount' => $tax,
                ]);

                return [
                    'transaction' => $transaction,
                    'subtotal' => $subtotal,
                    'total_price' => $totalPrice,
                    'items' => $resolvedItems,
                ];
            });
        } catch (\Exception $e) {
            if (str_starts_with($e->getMessage(), 'STOK_TIDAK_CUKUP')) {
                return response()->json([
                    'type' => 'about:blank',
                    'title' => 'Conflict',
                    'status' => Response::HTTP_CONFLICT,
                    'detail' => $e->getMessage(),
                    'instance' => request()->fullUrl(),
                ], Response::HTTP_CONFLICT, ['Content-Type' => 'application/problem+json']);
            }

            if (str_starts_with($e->getMessage(), 'UANG_TIDAK_CUKUP')) {
                return response()->json([
                    'type' => 'about:blank',
                    'title' => 'Unprocessable Entity',
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                    'detail' => $e->getMessage(),
                    'instance' => request()->fullUrl(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'application/problem+json']);
            }

            throw $e;
        }

        return response()->json($result, Response::HTTP_CREATED);
    }
}
