<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Inventory\App\Http\Controllers\Tenant\InventoryAdjustmentController;
use Modules\Inventory\App\Http\Controllers\Tenant\InventoryBalanceController;
use Modules\Inventory\App\Http\Controllers\Tenant\InventoryLocationController;
use Modules\Inventory\App\Http\Controllers\Tenant\InventoryMovementController;

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Locations
    Route::controller(InventoryLocationController::class)->name('inventory.locations.')->prefix('/inventory/locations')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // Balances
    Route::controller(InventoryBalanceController::class)->name('inventory.balances.')->prefix('/inventory/balances')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{variantId}', 'show')->name('show');
    });

    // Adjustments
    Route::controller(InventoryAdjustmentController::class)->name('inventory.adjustments.')->prefix('/inventory/adjustments')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
    });

    // Movements
    Route::controller(InventoryMovementController::class)->name('inventory.movements.')->prefix('/inventory/movements')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
