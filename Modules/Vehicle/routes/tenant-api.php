<?php

use Illuminate\Support\Facades\Route;
use Modules\Vehicle\App\Http\Controllers\Tenant\VehicleController;

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
    });
});
