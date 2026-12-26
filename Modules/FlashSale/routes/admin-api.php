<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\Admin\FlashSaleController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(FlashSaleController::class)->name('flash-sales.')->prefix('/flash-sales')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::post('/{id}/moderate', 'moderate')->whereNumber('id')->name('moderate');
    });

});
