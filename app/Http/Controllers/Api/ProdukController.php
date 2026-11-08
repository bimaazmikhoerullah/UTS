<?php

namespace App\Http\Controllers\Api;

use App\Events\StokDisesuaikan;
use App\Http\Controllers\Controller;
use App\Messaging\RabbitPublisher;
use App\Models\Category;
use App\Models\Outbox;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ProdukController extends Controller
{
    /**
     * Daftar semua produk dengan filter dan pencarian.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kategori' => 'nullable|string',
            'cari' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = Product::query()
            ->with(['category', 'unit'])
            ->when($validated['kategori'] ?? null, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $validated['kategori'])))
            ->when($validated['cari'] ?? null, fn ($q) => $q->where('name', 'like', "%{$validated['cari']}%")
                ->orWhere('sku', 'like', "%{$validated['cari']}%")
                ->orWhere('barcode', 'like', "%{$validated['cari']}%"))
            ->latest();

        $products = $query->get();

        return response()->json($products->values());
    }

    /**
     * Detail satu produk berdasarkan SKU.
     */
    public function show(string $sku): JsonResponse
    {
        $product = Product::with(['category', 'unit'])->where('sku', $sku)->first();

        if (! $product) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Product Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => "Produk dengan SKU {$sku} tidak ditemukan.",
                'instance' => request()->fullUrl(),
            ], Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/problem+json']);
        }

        return response()->json([
            'status' => 'sukses',
            'data' => $product,
        ]);
    }

    /**
     * Tambah produk baru.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:20|unique:products,sku',
            'nama' => 'nullable|string|max:255',
            'name' => 'required_without:nama|string|max:255',
            'kategori_id' => 'nullable|exists:categories,id',
            'unit_id' => 'nullable|exists:units,id',
            'barcode' => 'nullable|string|max:50|unique:products,barcode',
            'deskripsi' => 'nullable|string',
            'description' => 'nullable|string',
            'harga' => 'required|integer|min:0',
            'harga_grosir' => 'nullable|integer|min:0',
            'min_qty_grosir' => 'nullable|integer|min:1',
            'stock' => 'required|integer|min:0',
            'minimum_stock' => 'nullable|integer|min:0',
            'cost' => 'nullable|integer|min:0',
        ]);

        $product = DB::transaction(function () use ($validated) {
            return Product::create([
                'sku' => $validated['sku'],
                'name' => $validated['nama'] ?? $validated['name'],
                'category_id' => $validated['kategori_id'] ?? null,
                'unit_id' => $validated['unit_id'] ?? null,
                'barcode' => $validated['barcode'] ?? null,
                'description' => $validated['deskripsi'] ?? $validated['description'] ?? null,
                'harga' => (int) $validated['harga'],
                'harga_grosir' => isset($validated['harga_grosir']) ? (int) ($validated['harga_grosir'] ?? 0) : null,
                'min_qty_grosir' => $validated['min_qty_grosir'] ?? 10,
                'stock' => (int) $validated['stock'],
                'minimum_stock' => $validated['minimum_stock'] ?? 5,
                'cost' => isset($validated['cost']) ? (int) ($validated['cost'] ?? 0) : null,
            ]);
        })->load(['category', 'unit']);

        return response()->json([
            'status' => 'sukses',
            'pesan' => 'Produk berhasil ditambahkan.',
            'data' => $product,
        ], Response::HTTP_CREATED, [
            'Location' => url('/api/v1/produk/'.$product->sku),
        ]);
    }

    /**
     * Sesuaikan stok produk.
     * Menerima 'stok' (nilai absolut) atau 'quantity' (delta/penyesuaian).
     */
    public function adjustStock(Request $request, string $sku): JsonResponse
    {
        $validated = $request->validate([
            'stok' => 'nullable|integer|min:0',
            'quantity' => 'nullable|integer',
            'perubahan' => 'nullable|integer',
            'minimum_stock' => 'nullable|integer|min:0',
            'alasan' => 'nullable|string|max:255',
        ]);

        if (! array_key_exists('stok', $validated) && ! array_key_exists('quantity', $validated) && ! array_key_exists('perubahan', $validated)) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Validation Error',
                'status' => 422,
                'detail' => 'Stok, quantity, atau perubahan harus diisi.',
                'instance' => request()->fullUrl(),
            ], 422, ['Content-Type' => 'application/problem+json']);
        }

        $product = Product::where('sku', $sku)->first();

        if (! $product) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Product Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => "Produk dengan SKU {$sku} tidak ditemukan.",
                'instance' => request()->fullUrl(),
            ], Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/problem+json']);
        }

        $alasan = $validated['alasan'] ?? 'penyesuaian';
        $adjustment = $validated['quantity'] ?? $validated['perubahan'] ?? null;
        $newStock = $adjustment !== null
            ? (int) $product->stock + (int) $adjustment
            : (int) ($validated['stok'] ?? 0);

        if ($newStock < 0) {
            $currentStock = (int) $product->stock;

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Conflict',
                'status' => Response::HTTP_CONFLICT,
                'detail' => "Stok tidak cukup. Stok saat ini: {$currentStock}, permintaan pengurangan: ".abs((int) $adjustment),
                'instance' => request()->fullUrl(),
                'stok_tersedia' => $currentStock,
            ], Response::HTTP_CONFLICT, ['Content-Type' => 'application/problem+json']);
        }

        try {
            $event = new StokDisesuaikan(
                sku: $product->sku,
                perubahan: $newStock - (int) $product->stock,
                alasan: $alasan,
                stokSesudah: $newStock,
                harga: (int) $product->harga,
            );

            DB::transaction(function () use ($product, $newStock, $validated, $event, $alasan) {
                $product->update([
                    'stock' => $newStock,
                    'minimum_stock' => $validated['minimum_stock'] ?? $product->minimum_stock,
                ]);

                // Outbox sisi tulis
                Outbox::catat($event);

                // Publisher sisi baca
                try {
                    app(RabbitPublisher::class)->publish(
                        routingKey: "stok.{$alasan}",
                        data: $event->payload(),
                        messageId: $event->id,
                        type: 'StokDisesuaikan',
                    );
                } catch (\Throwable) {
                    Log::warning('Gagal mempublikasikan event penyesuaian stok ke RabbitMQ.', [
                        'event' => $event->id,
                        'routing_key' => "stok.{$alasan}",
                    ]);
                }
            });
        } catch (\Throwable $e) {
            throw $e;
        }

        return response()->json([
            'status' => 'sukses',
            'pesan' => 'Stok produk berhasil disesuaikan.',
            'data' => $product->fresh(['category', 'unit']),
        ]);
    }

    /**
     * Daftar semua kategori.
     */
    public function categories(Request $request): JsonResponse
    {
        $categories = Category::query()
            ->when($request->query('cari'), fn ($q) => $q->where('name', 'like', "%{$request->query('cari')}%"))
            ->latest()
            ->get();

        return response()->json([
            'status' => 'sukses',
            'total_data' => $categories->count(),
            'data' => $categories,
        ]);
    }

    /**
     * Tambah kategori baru.
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:categories,name',
            'slug' => 'required|string|max:100|unique:categories,slug',
            'description' => 'nullable|string',
        ]);

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'status' => 'sukses',
            'pesan' => 'Kategori berhasil ditambahkan.',
            'data' => $category,
        ], Response::HTTP_CREATED);
    }

    /**
     * Daftar semua satuan.
     */
    public function units(Request $request): JsonResponse
    {
        $units = Unit::query()
            ->when($request->query('cari'), fn ($q) => $q->where('name', 'like', "%{$request->query('cari')}%"))
            ->latest()
            ->get();

        return response()->json([
            'status' => 'sukses',
            'total_data' => $units->count(),
            'data' => $units,
        ]);
    }

    /**
     * Tambah satuan baru.
     */
    public function storeUnit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:units,name',
            'symbol' => 'required|string|max:10|unique:units,symbol',
        ]);

        $unit = Unit::create([
            'name' => $validated['name'],
            'symbol' => $validated['symbol'],
        ]);

        return response()->json([
            'status' => 'sukses',
            'pesan' => 'Satuan berhasil ditambahkan.',
            'data' => $unit,
        ], Response::HTTP_CREATED);
    }
}
