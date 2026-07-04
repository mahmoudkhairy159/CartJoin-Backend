<?php

use Illuminate\Support\Facades\Route;
use Modules\Shipping\App\Http\Controllers\Vendor\ShipmentController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Shipping Module
    |--------------------------------------------------------------------------
    | Vendor admins manage shipments for their own sub-orders (orders
    | containing their products in the active tenant). Dual-scoped
    | tenant_id + vendor_id. Guard: vendor-api.
    |
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {

    Route::controller(ShipmentController::class)
        ->name('shipments.')
        ->prefix('shipments')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{shipment}', 'show')->name('show')->whereNumber('shipment');
            Route::post('/{shipment}/tracking', 'addTracking')->name('tracking')->whereNumber('shipment');
            Route::post('/{shipment}/events', 'addEvent')->name('events')->whereNumber('shipment');
        });
});
