<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Shipping\App\Http\Controllers\User\ShipmentController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Shipping Module
    |--------------------------------------------------------------------------
    | Order shipment listing + tracking. Resolved through the user's own
    | order (wrong-user → 404). Guard: user-api.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::controller(ShipmentController::class)
        ->name('shipments.')
        ->prefix('shipments')
        ->group(function () {
            Route::get('/orders/{order}/progress', 'progress')->name('progress')->whereNumber('order');
            Route::get('/orders/{order}', 'listForOrder')->name('list-for-order')->whereNumber('order');
            Route::get('/{shipment}/tracking', 'track')->name('tracking')->whereNumber('shipment');
        });
});
