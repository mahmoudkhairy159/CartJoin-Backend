<?php

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\User\FlashSaleController;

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
    Route::apiResource('flashsales', FlashSaleController::class)->names('flashsale');
});
