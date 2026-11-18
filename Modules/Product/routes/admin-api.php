<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\Admin\ProductController;
use Modules\Product\App\Http\Controllers\Admin\ProductReviewController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Product Module
    |--------------------------------------------------------------------------
    | Platform-admin cross-tenant moderation surface. Guard: admin-api.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(ProductReviewController::class)->prefix('product/products')->name('products.')->group(function () {
        Route::get('/{id}/review', 'state')->whereNumber('id')->name('review');
        Route::get('/{id}/review/events', 'events')->whereNumber('id')->name('review.events');
        Route::post('/{id}/publish', 'approve')->whereNumber('id')->name('publish');
        Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
        Route::post('/{id}/unpublish', 'unpublish')->whereNumber('id')->name('unpublish');
    });

    Route::apiResource('product/products', ProductController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.products.index',
        'store' => 'admin-api.products.store',
        'show' => 'admin-api.products.show',
        'update' => 'admin-api.products.update',
        'destroy' => 'admin-api.products.destroy',
    ]);

});
