<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Coupon\App\Http\Controllers\Tenant\CouponController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Coupon Module
    |--------------------------------------------------------------------------
    |
    | Tenant admins manage their own tenant-scoped coupons. Tenant identity is
    | resolved from the authenticated tenant-api guard, never from the request
    | body. Permission gates live in the controller constructor and are
    | registered in config/tenant_acl.php (REQ-042-007).
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::controller(CouponController::class)->prefix('coupons')->name('coupons.')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        // Must precede /{id}, or 'export' is captured as an id. Throttled
        // because a spreadsheet build is expensive (sync export precedent).
        Route::get('/export', 'export')->middleware('throttle:10,1')->name('export');
        Route::get('/batches', 'batches')->name('batches.index');
        Route::post('/batches', 'storeBatch')->middleware('throttle:10,1')->name('batches.store');
        Route::get('/batches/{id}/export', 'exportBatch')->whereNumber('id')->middleware('throttle:30,1')->name('batches.export');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}/redemptions', 'redemptions')->name('redemptions.index');
    });

});
