<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\User\ShipmentTrackingController;

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    // Shipment tracking (read-only, tenant-scoped from session header)
    Route::controller(ShipmentTrackingController::class)
        ->name('shipping.')
        ->prefix('/shipments')
        ->group(function () {
            Route::get('/{id}/track', 'track')->name('track')->whereNumber('id');
        });

});
