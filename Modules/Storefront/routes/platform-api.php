<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\DiscoveryController;

Route::prefix('api/platform/v1')->middleware(['api', 'throttle:60,1'])->group(function (): void {
    Route::get('discovery', [DiscoveryController::class, 'browse'])->name('platform-api.discovery.index');
    Route::get('discovery/stores', [DiscoveryController::class, 'browseStores'])->name('platform-api.discovery.stores');
    Route::get('customer/purchases', [DiscoveryController::class, 'purchases'])->middleware('auth:user-api')->name('platform-api.customer.purchases');
});
