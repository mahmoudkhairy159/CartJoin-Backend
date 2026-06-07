<?php

use Illuminate\Support\Facades\Route;
use Modules\Driver\App\Http\Controllers\Admin\DriverController;

/*
    |--------------------------------------------------------------------------
    | API Routes
    |--------------------------------------------------------------------------
    |
    | Here is where you can register API routes for your application. These
    | routes are loaded by the RouteServiceProvider within a group which
    | is assigned the "api" middleware group. Enjoy building your API!
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // drivers routes
    Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {
        // Export/Import routes
        Route::post('/export', 'exportDrivers')->name('export');
        Route::post('/import', 'importDrivers')->name('import');
        Route::post('/import/validate', 'validateImportDrivers')->name('import.validate');
    });
    Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/{id}/profile', 'showProfile')->name('showProfile');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/restore-account', 'restoreDriverAccount')->name('restore-account');
    });
    // drivers  routes

});
