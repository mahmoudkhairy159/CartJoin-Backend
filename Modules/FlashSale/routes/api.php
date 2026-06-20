<?php

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\Http\Controllers\FlashSaleController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('flashsales', FlashSaleController::class)->names('flashsale');
});
