<?php

use Illuminate\Support\Facades\Route;
use Modules\Commission\Http\Controllers\CommissionController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('commissions', CommissionController::class)->names('commission');
});
