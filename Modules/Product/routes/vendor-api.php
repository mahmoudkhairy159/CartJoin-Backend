<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\Vendor\ProductController;
use Modules\Product\App\Http\Controllers\Vendor\ProductReviewController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Product Module
    |--------------------------------------------------------------------------
    | Vendor admins manage their own vendor-owned products on the current
    | tenant workspace (dual-scoped vendor_id + tenant_id). Guard: vendor-api.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::controller(ProductReviewController::class)->prefix('product/products')->name('products.')->group(function () {
        Route::get('/{id}/review', 'state')->whereNumber('id')->name('review');
        Route::get('/{id}/review/events', 'events')->whereNumber('id')->name('review.events');
        Route::post('/{id}/submit-for-review', 'submit')->whereNumber('id')->name('submitForReview');
    });

    Route::apiResource('product/products', ProductController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'vendor-api.products.index',
        'store' => 'vendor-api.products.store',
        'show' => 'vendor-api.products.show',
        'update' => 'vendor-api.products.update',
        'destroy' => 'vendor-api.products.destroy',
    ]);

});
