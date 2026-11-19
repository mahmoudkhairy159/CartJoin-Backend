<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Providers\ReconciliationRoutes;
use Modules\Payment\App\Http\Controllers\Tenant\PaymentController;
use Modules\Payment\App\Http\Controllers\Tenant\PaymentGatewayController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — Payment Module
|--------------------------------------------------------------------------
|
| Tenant admins manage payment gateways and approve/reject manual-capture
| payments. Tenant identity is resolved from the authenticated tenant-api
| guard, never from the request body.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    ReconciliationRoutes::register('payment');


    // ------------------------------------------------------------------
    // Payment gateways (CRUD)
    // ------------------------------------------------------------------
    Route::apiResource('payment-gateways', PaymentGatewayController::class)
        ->names('payment-gateways');

    // ------------------------------------------------------------------
    // Payments — read + manual capture actions
    // ------------------------------------------------------------------
    // Per-action tenantPermission checks are registered in the controller
    // constructor alongside auth:tenant-api, so they hold no matter how the
    // route is reached.
    Route::controller(PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
        Route::get('/{payment}/proof', 'proof')->whereNumber('payment')->name('proof');

        Route::post('/{payment}/approve', 'approve')->whereNumber('payment')->name('approve');
        Route::post('/{payment}/reject', 'reject')->whereNumber('payment')->name('reject');
    });

});
