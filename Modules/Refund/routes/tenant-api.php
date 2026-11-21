<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Providers\ReconciliationRoutes;
use Modules\Refund\App\Http\Controllers\Tenant\RefundController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — Refund Module
|--------------------------------------------------------------------------
|
| Tenant admins preview, create, and manually settle refunds for orders
| within their own tenant. Tenant identity is resolved from the
| authenticated tenant-api guard header (X-Tenant-ID), never the body.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    ReconciliationRoutes::register('refund');

    // Per-action tenantPermission is also registered in the controller
    // constructor so checks hold no matter how the route is reached.
    Route::post('orders/{order}/refunds/preview', [RefundController::class, 'preview'])
        ->whereNumber('order')
        ->name('refunds.preview');

    Route::post('orders/{order}/refunds', [RefundController::class, 'store'])
        ->whereNumber('order')
        ->name('refunds.store');

    Route::get('refunds', [RefundController::class, 'index'])
        ->name('refunds.index');

    Route::get('refunds/{refund}', [RefundController::class, 'show'])
        ->whereNumber('refund')
        ->name('refunds.show');

    Route::post('refunds/{refund}/settle', [RefundController::class, 'settle'])
        ->whereNumber('refund')
        ->name('refunds.settle');

    // BE-4: gateway refund inquiry for a stuck PENDING online leg.
    Route::post('refunds/{refund}/verify', [RefundController::class, 'verify'])
        ->whereNumber('refund')
        ->name('refunds.verify');

    Route::post('refunds/{refund}/withdraw', [RefundController::class, 'withdraw'])
        ->whereNumber('refund')
        ->name('refunds.withdraw');
});
