<?php

use Illuminate\Support\Facades\Route;
use Modules\Pricing\App\Http\Controllers\Tenant\ProductPriceController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Pricing Module
    |--------------------------------------------------------------------------
    | Tenant admins manage prices on their own catalog. Guard: tenant-api.
    | Only rows where vendor_id IS NULL are returned — tenant-owned prices.
    | Both tenant_id and the vendor_id=null scope are stamped from auth context,
    | never from the request body.
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::apiResource('product-prices', ProductPriceController::class)->names([
        'index' => 'pricing.product-prices.index',
        'store' => 'pricing.product-prices.store',
        'show' => 'pricing.product-prices.show',
        'update' => 'pricing.product-prices.update',
        'destroy' => 'pricing.product-prices.destroy',
    ]);

});
