<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\Tenant\GiftCardDeliveryController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('gift-cards/{publicId}/deliveries', [GiftCardDeliveryController::class, 'index'])
        ->whereUuid('publicId')->name('gift-cards.deliveries.index')->middleware('tenantPermission:gift-cards.show');
    Route::post('gift-cards/{publicId}/deliveries', [GiftCardDeliveryController::class, 'reissue'])
        ->whereUuid('publicId')->name('gift-cards.deliveries.reissue')->middleware('tenantPermission:gift-cards.delivery-manage');
});
