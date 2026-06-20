<?php

use Illuminate\Support\Facades\Route;
use Modules\Refund\Http\Controllers\RefundController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('refunds', RefundController::class)->names('refund');
});
