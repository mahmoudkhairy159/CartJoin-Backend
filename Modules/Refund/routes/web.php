<?php

use Illuminate\Support\Facades\Route;
use Modules\Refund\Http\Controllers\RefundController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('refunds', RefundController::class)->names('refund');
});
