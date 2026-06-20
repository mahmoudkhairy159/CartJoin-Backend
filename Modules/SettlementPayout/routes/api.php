<?php

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\Http\Controllers\SettlementPayoutController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('settlementpayouts', SettlementPayoutController::class)->names('settlementpayout');
});
