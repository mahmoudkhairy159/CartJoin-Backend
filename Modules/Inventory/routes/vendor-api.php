<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\App\Http\Controllers\Vendor\InventoryAdjustmentController;
use Modules\Inventory\App\Http\Controllers\Vendor\InventoryBalanceController;

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Balances (vendor's own variants)
    Route::controller(InventoryBalanceController::class)->name('inventory.balances.')->prefix('/inventory/balances')->group(function () {
        Route::get('/', 'index')->name('index');
    });

    // Adjustments
    Route::controller(InventoryAdjustmentController::class)->name('inventory.adjustments.')->prefix('/inventory/adjustments')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });

});
