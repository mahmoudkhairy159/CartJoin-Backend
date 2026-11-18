<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Inventory\App\Http\Controllers\Admin\InventoryBalanceController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(InventoryBalanceController::class)->name('inventory.balances.')->prefix('/inventory/balances')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
