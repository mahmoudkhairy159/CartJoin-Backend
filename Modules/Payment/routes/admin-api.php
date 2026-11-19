<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Providers\ReconciliationRoutes;
use Modules\Payment\App\Http\Controllers\Admin\PaymentController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — Payment Module
|--------------------------------------------------------------------------
|
| Platform admin has read-only cross-tenant access to payment transactions.
| Admin identity is resolved from the admin-api guard.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    ReconciliationRoutes::register('payment', true);

    Route::controller(PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
    });
});
