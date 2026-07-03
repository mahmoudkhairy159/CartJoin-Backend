<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\Vendor\ProductController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Product Module
    |--------------------------------------------------------------------------
    | Vendor admins manage their own vendor-owned products on the current
    | tenant workspace (dual-scoped vendor_id + tenant_id). Guard: vendor-api.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::controller(ProductController::class)->prefix('product/products')->name('products.')->group(function () {
        Route::post('/{id}/submit-for-review', 'submitForReview')->name('submitForReview');
    });

    Route::apiResource('product/products', ProductController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'vendor-api.products.index',
        'store' => 'vendor-api.products.store',
        'show' => 'vendor-api.products.show',
        'update' => 'vendor-api.products.update',
        'destroy' => 'vendor-api.products.destroy',
    ]);

});
