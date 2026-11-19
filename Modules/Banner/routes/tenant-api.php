<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Banner\App\Http\Controllers\Tenant\BannerController;
use Modules\Banner\App\Http\Controllers\Tenant\BannerDestinationController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Banner Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Banners routes
    Route::get('banners/destinations', [BannerDestinationController::class, 'index'])
        ->middleware(['auth:tenant-api', 'tenantPermission:banners.show'])
        ->name('banners.destinations');

    Route::controller(BannerController::class)->prefix('banners')->name('banners.')->group(function () {
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
    });

    Route::apiResource('banners', BannerController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names([
            'index' => 'tenant-api.banners.index',
            'store' => 'tenant-api.banners.store',
            'show' => 'tenant-api.banners.show',
            'update' => 'tenant-api.banners.update',
            'destroy' => 'tenant-api.banners.destroy',
        ]);

});
