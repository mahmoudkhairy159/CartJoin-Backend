<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\User\ProductController;
use Modules\Storefront\App\Http\Middleware\MaintenanceModeMiddleware;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Product Module
    |--------------------------------------------------------------------------
    | Storefront read-only product browsing. Guard: user-api.
    | Results scoped to the customer's tenant and published products only.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware(MaintenanceModeMiddleware::class)->group(function () {

    Route::controller(ProductController::class)->prefix('product/products')->name('products.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{slug}', 'show')->name('show');
    });

});
