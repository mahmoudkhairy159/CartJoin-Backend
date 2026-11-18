<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Shipping\App\Http\Controllers\Vendor\PackingManifestController;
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

    Route::controller(PackingManifestController::class)
        ->prefix('shipping/orders/{order}/packing')->name('packing.')->whereNumber('order')->group(function (): void {
            Route::get('/', 'state')->name('state');
            Route::get('/events', 'events')->name('events');
            Route::post('/save', 'save')->name('save');
            Route::post('/seal', 'seal')->name('seal');
            Route::post('/reopen', 'reopen')->name('reopen');
            Route::post('/void-parcel', 'voidParcel')->name('void-parcel');
        });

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
