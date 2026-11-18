<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\Admin\StorefrontSettingsController;
use Modules\Storefront\App\Http\Controllers\DiscoveryController;

Route::prefix('v1/discovery')->name('admin-api.discovery.')->middleware(['auth:admin-api', 'permission:discovery.review'])->group(function (): void {
    Route::get('', [DiscoveryController::class, 'queue'])->name('index');
    Route::put('stores/{tenant}', [DiscoveryController::class, 'reviewStore'])->whereNumber('tenant')->name('stores.review');
    Route::put('stores/{tenant}/offers/{product}', [DiscoveryController::class, 'reviewOffer'])->whereNumber('tenant')->whereNumber('product')->name('offers.review');
});

/*
    |--------------------------------------------------------------------------
    | Platform Admin Routes — Storefront
    |--------------------------------------------------------------------------
    |
    | Read-only oversight of any tenant's storefront settings. The tenant is
    | selected via the ?tenant_id= query param (sanctioned Principle-I
    | exception for the platform-admin surface, matching Banner/Settings).
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::prefix('storefront')->name('storefront.')->group(function () {
        Route::get('/settings', [StorefrontSettingsController::class, 'show'])->name('settings.show');
    });
});
