<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Refund\App\Http\Controllers\User\RefundController;

/*
|--------------------------------------------------------------------------
| User API Routes — Refund Module
|--------------------------------------------------------------------------
|
| Customers may only view their own refunds (derived through order
| ownership — refunds carry no user_id of their own). Read-only surface.
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/{refund}', [RefundController::class, 'show'])->whereNumber('refund')->name('refunds.show');
});
