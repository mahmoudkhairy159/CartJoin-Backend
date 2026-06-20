<?php

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\Http\Controllers\OrderReturnController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('orderreturns', OrderReturnController::class)->names('orderreturn');
});
