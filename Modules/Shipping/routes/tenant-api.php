<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Shipping\App\Http\Controllers\Tenant\PackingManifestController;
use Modules\Shipping\App\Http\Controllers\Tenant\ShipmentController as TenantShipmentController;
use Modules\Shipping\App\Http\Controllers\Tenant\ShippingMethodController;
use Modules\Shipping\App\Http\Controllers\Tenant\ShippingRateController;
use Modules\Shipping\App\Http\Controllers\Tenant\ShippingZoneController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Shipping Module
    |--------------------------------------------------------------------------
    | Zones, methods, rates CRUD + shipment lifecycle. Scoped to the
    | resolved tenant_id (never the body). Guard: tenant-api.
    |
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {

    Route::controller(PackingManifestController::class)
        ->prefix('shipping/orders/{order}/packing')->name('packing.')->whereNumber('order')->group(function (): void {
            Route::get('/', 'state')->name('state');
            Route::get('/events', 'events')->name('events');
            Route::post('/retry-fulfillment', 'retryProjection')->name('retry-fulfillment');
            Route::post('/confirm-physical', 'confirmPhysical')->name('confirm-physical');
            Route::post('/save', 'save')->name('save');
            Route::post('/seal', 'seal')->name('seal');
            Route::post('/reopen', 'reopen')->name('reopen');
            Route::post('/void-parcel', 'voidParcel')->name('void-parcel');
        });

    // --- Zones ---
    Route::apiResource('shipping/zones', ShippingZoneController::class)
        ->names('shipping-zones')
        ->whereNumber('zones');

    // --- Methods (nested under zone for create; flat otherwise) ---
    Route::get('shipping/methods', [ShippingMethodController::class, 'index'])->name('shipping-methods.index');
    Route::post('shipping/zones/{zone}/methods', [ShippingMethodController::class, 'store'])->name('shipping-methods.store')->whereNumber('zone');
    Route::get('shipping/methods/{method}', [ShippingMethodController::class, 'show'])->name('shipping-methods.show')->whereNumber('method');
    Route::put('shipping/methods/{method}', [ShippingMethodController::class, 'update'])->name('shipping-methods.update')->whereNumber('method');
    Route::delete('shipping/methods/{method}', [ShippingMethodController::class, 'destroy'])->name('shipping-methods.destroy')->whereNumber('method');
    Route::get('shipping/zones/{zone}/methods', [ShippingMethodController::class, 'listForZone'])->name('shipping-methods.list-for-zone')->whereNumber('zone');

    // --- Rates (nested under method for create; flat otherwise) ---
    Route::get('shipping/rates', [ShippingRateController::class, 'index'])->name('shipping-rates.index');
    Route::post('shipping/methods/{method}/rates', [ShippingRateController::class, 'store'])->name('shipping-rates.store')->whereNumber('method');
    Route::get('shipping/rates/{rate}', [ShippingRateController::class, 'show'])->name('shipping-rates.show')->whereNumber('rate');
    Route::put('shipping/rates/{rate}', [ShippingRateController::class, 'update'])->name('shipping-rates.update')->whereNumber('rate');
    Route::delete('shipping/rates/{rate}', [ShippingRateController::class, 'destroy'])->name('shipping-rates.destroy')->whereNumber('rate');
    Route::get('shipping/methods/{method}/rates', [ShippingRateController::class, 'listForMethod'])->name('shipping-rates.list-for-method')->whereNumber('method');

    // --- Shipments ---
    Route::controller(TenantShipmentController::class)
        ->name('shipments.')
        ->prefix('shipments')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{shipment}', 'show')->name('show')->whereNumber('shipment');
            Route::put('/{shipment}', 'update')->name('update')->whereNumber('shipment');
            Route::post('/{shipment}/tracking', 'addTracking')->name('tracking')->whereNumber('shipment');
            Route::post('/{shipment}/events', 'addEvent')->name('events')->whereNumber('shipment');
            Route::post('/{shipment}/delivery-exceptions', 'deliveryException')->name('delivery-exceptions')->whereNumber('shipment');
        });
});
