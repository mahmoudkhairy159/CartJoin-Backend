<?php

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Http\Controllers\User\PaymentController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::apiResource('payments', PaymentController::class)->names('payment');

    Route::post('payments/{payment}/proof', [PaymentController::class, 'proof'])
        ->name('payment.proof');
});
