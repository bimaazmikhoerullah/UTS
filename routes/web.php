<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $products = Product::orderBy('name')->get();

    return inertia('welcome', [
        'products' => $products,
    ]);
})->name('home');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('kasir', function () {
            return inertia('kasir/index');
        })->name('kasir');
        Route::get('produk', function () {
            return inertia('produk/index');
        })->name('produk');
        Route::get('produk/tambah', function () {
            return inertia('produk/tambah');
        })->name('produk.tambah');
        Route::get('produk/kategori', function () {
            return inertia('produk/kategori');
        })->name('produk.kategori');
        Route::get('produk/satuan', function () {
            return inertia('produk/satuan');
        })->name('produk.satuan');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
