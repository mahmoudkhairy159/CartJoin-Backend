<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Coupon\App\Http\Controllers\User\CouponController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Coupon Module
    |--------------------------------------------------------------------------
    |
    | Customers do not manage coupons; they check whether a code applies to
    | their cart. The endpoint is throttled because a coupon-code check is an
    | oracle for guessing valid codes (documentation/modules/coupon.md,
    | "Risks & edge cases" — brute-force code guessing).
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(CouponController::class)->prefix('coupons')->name('coupons.')->group(function () {
        Route::post('/apply', 'apply')->middleware('throttle:20,1')->name('apply');
    });

});
