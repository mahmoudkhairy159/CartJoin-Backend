<?php

use Illuminate\Support\Facades\Route;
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

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // ------------------------------------------------------------------
    // Payment gateways (CRUD)
    // ------------------------------------------------------------------
    Route::apiResource('payment-gateways', PaymentGatewayController::class)
        ->names('payment-gateways');

    // ------------------------------------------------------------------
    // Payments — manual capture actions
    // ------------------------------------------------------------------
    Route::controller(PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{payment}', 'show')->name('show');

        // Manual capture: approve / reject
        Route::post('/{payment}/approve', 'approve')
            ->name('approve')
            ->middleware('tenantPermission:payments.capture.confirm');
        Route::post('/{payment}/reject', 'reject')
            ->name('reject')
            ->middleware('tenantPermission:payments.capture.confirm');
    });

});
