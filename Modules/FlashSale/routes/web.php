<?php

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\Http\Controllers\FlashSaleController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('flashsales', FlashSaleController::class)->names('flashsale');
});
