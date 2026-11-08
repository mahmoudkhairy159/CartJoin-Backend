<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\Tenant\StorefrontHomeConfigController;
use Modules\Storefront\App\Http\Controllers\Tenant\StorefrontSettingsController;

/*
    |--------------------------------------------------------------------------
    | Tenant Admin Routes — Storefront
    |--------------------------------------------------------------------------
    |
    | The acting tenant's OWN storefront settings and home-page layout. The
    | tenant is resolved from the JWT inside each controller action (never from
    | a route segment or body), so cross-tenant access is unrepresentable.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::prefix('storefront')->name('storefront.')->group(function () {
        Route::get('/settings', [StorefrontSettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [StorefrontSettingsController::class, 'update'])->name('settings.update');

        Route::get('/home-config', [StorefrontHomeConfigController::class, 'show'])->name('home-config.show');
        Route::put('/home-config', [StorefrontHomeConfigController::class, 'update'])->name('home-config.update');
        Route::get('/home-config/categories', [StorefrontHomeConfigController::class, 'categories'])->name('home-config.categories');
    });
});
