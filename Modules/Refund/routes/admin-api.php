<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Providers\ReconciliationRoutes;
use Modules\Refund\App\Http\Controllers\Admin\RefundController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — Refund Module
|--------------------------------------------------------------------------
|
| Platform Admin has read-only, cross-tenant visibility into refunds.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    ReconciliationRoutes::register('refund', true);
});

Route::prefix('v1')->name('admin-api.')->middleware(['auth:admin-api', 'permission:refunds.show'])->group(function () {
    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/{refund}', [RefundController::class, 'show'])->whereNumber('refund')->name('refunds.show');
});
