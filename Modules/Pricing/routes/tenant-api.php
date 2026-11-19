<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Pricing\App\Http\Controllers\Tenant\ProductPriceController;
use Modules\Pricing\App\Http\Controllers\Tenant\StaffPriceListPreviewController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Pricing Module
    |--------------------------------------------------------------------------
    | Tenant admins manage every price row of their own catalog — tenant-owned
    | AND vendor-set (vendors price products inside the tenant's catalog).
    | Guard: tenant-api. tenant_id is stamped from auth context, never from
    | the request body; the vendor guard stays dual-scoped (vendor_id + tenant_id).
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::post('price-lists/{id}/preview', [StaffPriceListPreviewController::class, 'show'])
        ->whereNumber('id')->middleware(['auth:tenant-api', 'tenantPermission:price_lists.show'])
        ->name('price-lists.preview');

    Route::apiResource('product-prices', ProductPriceController::class)->names([
        'index' => 'pricing.product-prices.index',
        'store' => 'pricing.product-prices.store',
        'show' => 'pricing.product-prices.show',
        'update' => 'pricing.product-prices.update',
        'destroy' => 'pricing.product-prices.destroy',
    ]);

});
