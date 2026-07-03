<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\App\Http\Controllers\Tenant\AttributeController;
use Modules\Product\App\Http\Controllers\Tenant\AttributeGroupController;
use Modules\Product\App\Http\Controllers\Tenant\AttributeValueController;
use Modules\Product\App\Http\Controllers\Tenant\ProductController;
use Modules\Product\App\Http\Controllers\Tenant\ProductImageController;
use Modules\Product\App\Http\Controllers\Tenant\ProductVariantController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Product Module
    |--------------------------------------------------------------------------
    | Tenant admins manage their own tenant-scoped catalog. Guard: tenant-api.
    | Tenant identity is resolved from the authenticated tenant, never the body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // ----- Products -----
    Route::controller(ProductController::class)->prefix('product/products')->name('products.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'export')->name('export');
        Route::post('/import', 'import')->name('import');
        Route::post('/{id}/publish', 'publish')->name('publish');
        Route::post('/{id}/unpublish', 'unpublish')->name('unpublish');

        // Variants nested under a product.
        Route::get('/{productId}/variants', [ProductVariantController::class, 'index'])->name('variants.index');
        Route::post('/{productId}/variants/generate', [ProductVariantController::class, 'generate'])->name('variants.generate');
        Route::put('/{productId}/variants/{variantId}', [ProductVariantController::class, 'update'])->name('variants.update');
        Route::delete('/{productId}/variants/{variantId}', [ProductVariantController::class, 'destroy'])->name('variants.destroy');

        // Images nested under a product.
        Route::post('/{productId}/images', [ProductImageController::class, 'upload'])->name('images.upload');
        Route::put('/{productId}/images/reorder', [ProductImageController::class, 'reorder'])->name('images.reorder');
        Route::delete('/{productId}/images/{imageId}', [ProductImageController::class, 'delete'])->name('images.delete');
    });

    Route::apiResource('product/products', ProductController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.products.index',
        'store' => 'tenant-api.products.store',
        'show' => 'tenant-api.products.show',
        'update' => 'tenant-api.products.update',
        'destroy' => 'tenant-api.products.destroy',
    ]);

    // ----- Attributes -----
    Route::apiResource('product/attributes', AttributeController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.attributes.index',
        'store' => 'tenant-api.attributes.store',
        'show' => 'tenant-api.attributes.show',
        'update' => 'tenant-api.attributes.update',
        'destroy' => 'tenant-api.attributes.destroy',
    ]);

    // ----- Attribute Groups -----
    Route::apiResource('product/attribute-groups', AttributeGroupController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.attribute-groups.index',
        'store' => 'tenant-api.attribute-groups.store',
        'show' => 'tenant-api.attribute-groups.show',
        'update' => 'tenant-api.attribute-groups.update',
        'destroy' => 'tenant-api.attribute-groups.destroy',
    ]);

    // ----- Attribute Values -----
    Route::apiResource('product/attribute-values', AttributeValueController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.attribute-values.index',
        'store' => 'tenant-api.attribute-values.store',
        'show' => 'tenant-api.attribute-values.show',
        'update' => 'tenant-api.attribute-values.update',
        'destroy' => 'tenant-api.attribute-values.destroy',
    ]);

});
