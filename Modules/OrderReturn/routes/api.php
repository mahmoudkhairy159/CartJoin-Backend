<?php

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\Http\Controllers\OrderReturnController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('orderreturns', OrderReturnController::class)->names('orderreturn');
});
