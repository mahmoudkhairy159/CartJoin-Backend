<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\User\GiftCardPurchaseController;

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function (): void {
    Route::get('gift-card-offers', [GiftCardPurchaseController::class, 'offers'])->name('gift-card-offers.index');
    Route::get('gift-card-purchases', [GiftCardPurchaseController::class, 'index'])->name('gift-card-purchases.index');
    Route::get('gift-card-purchases/{publicId}', [GiftCardPurchaseController::class, 'show'])->whereUuid('publicId')->name('gift-card-purchases.show');
    Route::post('gift-card-purchases', [GiftCardPurchaseController::class, 'store'])->middleware('throttle:10,1')->name('gift-card-purchases.store');
});
