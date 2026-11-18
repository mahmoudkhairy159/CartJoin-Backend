<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Pricing\App\Http\Controllers\Vendor\ProductPriceController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Pricing Module
    |--------------------------------------------------------------------------
    | Vendor admin manages own prices (dual-scoped: vendor_id + tenant_id).
    | Both fields stamped from auth context — never the request body.
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::apiResource('product-prices', ProductPriceController::class)->names([
        'index' => 'pricing.product-prices.index',
        'store' => 'pricing.product-prices.store',
        'show' => 'pricing.product-prices.show',
        'update' => 'pricing.product-prices.update',
        'destroy' => 'pricing.product-prices.destroy',
    ]);

});
