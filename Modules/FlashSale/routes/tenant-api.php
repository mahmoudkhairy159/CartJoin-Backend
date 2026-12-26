<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\Tenant\FlashSaleController;
use Modules\FlashSale\App\Http\Controllers\Tenant\FlashSaleMarketplaceController;
use Modules\FlashSale\App\Http\Controllers\Tenant\FlashSaleProductController;

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Flash Sales
    Route::controller(FlashSaleController::class)->name('flash-sales.')->prefix('/flash-sales')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/schedule-options', 'scheduleOptions')->name('schedule-options');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/activate', 'activate')->name('activate');
        Route::post('/{id}/end', 'end')->name('end');
        Route::post('/{id}/cancel', 'cancel')->name('cancel');
    });

    // Flash Sale Products (nested under flash sales)
    Route::controller(FlashSaleProductController::class)->name('flash-sale-products.')->prefix('/flash-sales/{flashSaleId}/products')->where(['flashSaleId' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::patch('/{variantId}', 'update')->whereNumber('variantId')->name('update');
        Route::delete('/{variantId}', 'destroy')->whereNumber('variantId')->name('destroy');
    });

    Route::controller(FlashSaleMarketplaceController::class)->name('flash-sales.')->prefix('/flash-sales/{id}')->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/proposals', 'proposals')->name('proposals.index');
        Route::post('/proposals/{proposalId}/approve', 'approve')->whereNumber('proposalId')->name('proposals.approve');
        Route::post('/proposals/{proposalId}/reject', 'reject')->whereNumber('proposalId')->name('proposals.reject');
        Route::get('/report', 'report')->name('report');
    });

});
