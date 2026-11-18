<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\Tenant\FlashSaleController;
use Modules\FlashSale\App\Http\Controllers\Tenant\FlashSaleProductController;

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Flash Sales
    Route::controller(FlashSaleController::class)->name('flash-sales.')->prefix('/flash-sales')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/activate', 'activate')->name('activate');
        Route::post('/{id}/end', 'end')->name('end');
        Route::post('/{id}/cancel', 'cancel')->name('cancel');
    });

    // Flash Sale Products (nested under flash sales)
    Route::controller(FlashSaleProductController::class)->name('flash-sale-products.')->prefix('/flash-sales/{flashSaleId}/products')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{variantId}', 'destroy')->name('destroy');
    });

});
