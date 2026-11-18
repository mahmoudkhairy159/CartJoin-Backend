<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Banner\App\Http\Controllers\Admin\BannerController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Banner Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Banners routes
    Route::controller(BannerController::class)->prefix('banners')->name('banners.')->group(function () {
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
    });

    Route::apiResource('banners', BannerController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names([
            'index' => 'admin-api.banners.index',
            'store' => 'admin-api.banners.store',
            'show' => 'admin-api.banners.show',
            'update' => 'admin-api.banners.update',
            'destroy' => 'admin-api.banners.destroy',
        ]);

});
