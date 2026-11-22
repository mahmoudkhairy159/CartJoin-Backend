<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Middleware\MaintenanceModeMiddleware;
use Modules\Vendor\App\Http\Controllers\User\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\User\VendorController;

Route::prefix('v1')->name('user-api.')->middleware(MaintenanceModeMiddleware::class)->group(function () {

    // Storefront-facing read-only vendor browsing.
    Route::controller(VendorController::class)->name('vendors.')->prefix('/vendors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/slug/{slug}', 'getBySlug')->name('by-slug');
        Route::get('/{id}', 'show')->name('show');
    });

    // Storefront-facing read-only vendor addresses.
    Route::controller(VendorAddressController::class)->name('vendor-addresses.')->prefix('/vendor-addresses')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

});
