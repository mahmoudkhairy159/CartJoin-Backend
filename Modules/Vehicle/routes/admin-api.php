<?php

use Illuminate\Support\Facades\Route;
use Modules\Vehicle\App\Http\Controllers\Admin\SpecialOptionController;
use Modules\Vehicle\App\Http\Controllers\Admin\VehicleBrandController;
use Modules\Vehicle\App\Http\Controllers\Admin\VehicleController;
use Modules\Vehicle\App\Http\Controllers\Admin\VehicleModelController;
use Modules\Vehicle\App\Http\Controllers\Admin\VehicleModelTypeController;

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

    // Vehicle Brands routes
    Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/import', 'importVehicleBrandModelType')->name('import');
        Route::post('/import/validate', 'validateImportVehicleBrandModelType')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::post('/update/{id}', 'update')->name('update');
        Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/reorder', 'reorder')->name('reorder');
        Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');
        Route::get('/{id}', 'show')->name('show');
    });
    // Vehicle Brands routes

    // Vehicle Models routes
    Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/reorder', 'reorder')->name('reorder');
        Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');
        Route::get('/{id}', 'show')->name('show');
    });
    // Vehicle Models routes

    // Vehicle Model Types routes
    Route::controller(VehicleModelTypeController::class)->name('vehicle_model_types.')->prefix('/vehicle-model-types')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/reorder', 'reorder')->name('reorder');
        Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');
        Route::get('/model/{model_id}', 'getByModelId')->name('getByModelId');
        Route::get('/{id}', 'show')->name('show');
    });
    // Vehicle Model Types routes

    // Special Options routes
    Route::controller(SpecialOptionController::class)->name('special_options.')->prefix('/special-options')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/reorder', 'reorder')->name('reorder');
        Route::get('/{id}', 'show')->name('show');
    });
    // Special Options routes

    // vehicle list

    Route::controller(VehicleController::class)->prefix('vehicles')->name('vehicles.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/dropdown', 'listDropdown')->name('dropdown');
        Route::get('/by-contract', 'getByContract')->name('by-contract');
        Route::post('/import', 'importVehicles')->name('import');
        Route::post('/import/validate', 'validateImportVehicles')->name('import.validate');
        Route::post('/', 'store')->name('store');
        // Export vehicles
        Route::post('/export', 'exportVehicles')->name('export');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::post('/reorder', 'reorder')->name('reorder');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');

    });
});
