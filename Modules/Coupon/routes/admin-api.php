<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Coupon\App\Http\Controllers\Admin\CouponController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Coupon Module
    |--------------------------------------------------------------------------
    |
    | Platform admins manage coupons across every tenant. Authentication and
    | per-action permission gates are declared in the controller constructor
    | (REQ-042-007); every key used there is registered in config/acl.php.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(CouponController::class)->prefix('coupons')->name('coupons.')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        // Must precede /{id}, or 'export' is captured as an id. Throttled
        // because a spreadsheet build is expensive (sync export precedent).
        Route::get('/export', 'export')->middleware('throttle:10,1')->name('export');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}/redemptions', 'redemptions')->name('redemptions.index');
    });

});
