<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\Admin\ProductController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Product Module
    |--------------------------------------------------------------------------
    | Platform-admin cross-tenant moderation surface. Guard: admin-api.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::apiResource('product/products', ProductController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.products.index',
        'store' => 'admin-api.products.store',
        'show' => 'admin-api.products.show',
        'update' => 'admin-api.products.update',
        'destroy' => 'admin-api.products.destroy',
    ]);

});
