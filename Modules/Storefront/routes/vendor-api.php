<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\DiscoveryController;

Route::prefix('v1/discovery')->name('vendor-api.discovery.')->middleware(['auth:vendor-api', 'vendorPermission:vendor.discovery.manage'])->group(function (): void {
    Route::get('', [DiscoveryController::class, 'vendor'])->name('show');
    Route::put('consent', [DiscoveryController::class, 'consent'])->name('consent');
});
