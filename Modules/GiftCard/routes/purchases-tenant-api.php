<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\Tenant\GiftCardPurchaseController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('gift-card-offers', [GiftCardPurchaseController::class, 'offers'])
        ->middleware('tenantPermission:gift-cards.purchase-offers.show')->name('gift-card-offers.index');
    Route::post('gift-card-offers', [GiftCardPurchaseController::class, 'storeOffer'])
        ->middleware('tenantPermission:gift-cards.purchase-offers.manage')->name('gift-card-offers.store');
    Route::put('gift-card-offers/{publicId}', [GiftCardPurchaseController::class, 'updateOffer'])->whereUuid('publicId')
        ->middleware('tenantPermission:gift-cards.purchase-offers.manage')->name('gift-card-offers.update');
    Route::get('gift-card-purchases', [GiftCardPurchaseController::class, 'index'])
        ->middleware('tenantPermission:gift-cards.purchase-offers.show')->name('gift-card-purchases.index');
    Route::get('gift-card-purchases/{publicId}', [GiftCardPurchaseController::class, 'show'])->whereUuid('publicId')
        ->middleware('tenantPermission:gift-cards.purchase-offers.show')->name('gift-card-purchases.show');
    Route::post('gift-card-purchases/{publicId}/chargeback-review', [GiftCardPurchaseController::class, 'chargeback'])->whereUuid('publicId')
        ->middleware('tenantPermission:gift-cards.purchase-reversals.manage')->name('gift-card-purchases.chargeback');
    Route::post('gift-card-purchases/{publicId}/chargeback-decision', [GiftCardPurchaseController::class, 'decideChargeback'])->whereUuid('publicId')
        ->middleware('tenantPermission:gift-cards.purchase-reversals.manage')->name('gift-card-purchases.chargeback-decision');
});
