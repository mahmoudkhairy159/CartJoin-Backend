<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\User\FlashSaleController;

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(FlashSaleController::class)->name('flash-sales.')->prefix('/flash-sales')->group(function () {
        Route::get('/active', 'active')->name('active');
    });

});
