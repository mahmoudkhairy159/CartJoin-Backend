<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Shipping\App\Http\Controllers\Admin\PackingManifestController;
use Modules\Shipping\App\Http\Controllers\Admin\ShipmentController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Shipping Module
    |--------------------------------------------------------------------------
    | Cross-tenant shipment oversight. Guard: admin-api.
    |
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    Route::controller(PackingManifestController::class)
        ->prefix('shipping/orders/{order}/packing')->name('packing.')->whereNumber('order')->group(function (): void {
            Route::get('/', 'state')->name('state');
            Route::get('/events', 'events')->name('events');
        });
    Route::controller(ShipmentController::class)
        ->name('shipments.')
        ->prefix('shipments')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{shipment}', 'show')->name('show')->whereNumber('shipment');
        });
});
