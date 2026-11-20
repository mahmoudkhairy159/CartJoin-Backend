<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Wallet\App\Http\Controllers\User\WalletController;

/**
 * Customer (user-api) Wallet routes (T057).
 * Tenant identity resolved from authenticated context only.
 */
Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function (): void {
    Route::prefix('wallet')->name('wallet.')->group(function (): void {
        Route::get('cashback', [\Modules\Wallet\App\Http\Controllers\CashbackController::class, 'activity'])->name('cashback.index');
        Route::get('accounts', [WalletController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{publicId}', [WalletController::class, 'show'])->name('accounts.show')->whereUuid('publicId');
        Route::get('accounts/{publicId}/ledger', [WalletController::class, 'ledger'])->name('accounts.ledger')->whereUuid('publicId');
    });

    // Cart Wallet commands (preview/apply/remove).
    Route::prefix('cart/wallet')->name('wallet.cart.')->group(function (): void {
        Route::post('preview', [WalletController::class, 'preview'])->name('preview');
        Route::put('/', [WalletController::class, 'apply'])->name('apply');
        Route::delete('/', [WalletController::class, 'remove'])->name('remove');
    });
});
