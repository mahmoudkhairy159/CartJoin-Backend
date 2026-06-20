<?php

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\Http\Controllers\SettlementPayoutController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('settlementpayouts', SettlementPayoutController::class)->names('settlementpayout');
});
