<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\User\FlashSaleController;
use Modules\FlashSale\App\Http\Controllers\User\FlashSaleReminderController;

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(FlashSaleController::class)->name('flash-sales.')->prefix('/flash-sales')->group(function () {
        Route::get('/active', 'active')->name('active');
        Route::get('/upcoming', 'upcoming')->name('upcoming');
        Route::get('/{slug}', 'show')->name('show');
    });

    Route::controller(FlashSaleReminderController::class)->name('flash-sales.reminder.')->prefix('/flash-sales/{id}/reminder')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'store')->name('store');
        Route::delete('/', 'destroy')->name('destroy');
    });

});
