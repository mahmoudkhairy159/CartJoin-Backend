<?php

use Illuminate\Support\Facades\Route;
use Modules\Maintenance\App\Http\Controllers\Admin\CarWashController;
use Modules\Maintenance\App\Http\Controllers\Admin\EmergencyController;
use Modules\Maintenance\App\Http\Controllers\Admin\FuelBrandController;
use Modules\Maintenance\App\Http\Controllers\Admin\GasStationController;
use Modules\Maintenance\App\Http\Controllers\Admin\MaintenanceRouteController;
use Modules\Maintenance\App\Http\Controllers\Admin\OfficeController;
use Modules\Maintenance\App\Http\Controllers\Admin\ServiceCenterController;
use Modules\Maintenance\App\Http\Controllers\Admin\ServiceRouteController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Service Centers routes
    Route::controller(ServiceCenterController::class)->prefix('/service-centers')->name('service-centers.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/', 'index')->name('index');
        Route::get('/service-type/{serviceType}', 'indexByServiceType')->name('index_by_service_type');
        Route::get('/status/{status}', 'getByStatus')->name('get_by_status');
        Route::post('/import', 'importServiceCenters')->name('import');
        Route::post('/import/validate', 'validateImportServiceCenters')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle_status');
        Route::post('/export', 'exportServiceCenters')->name('export');
    });

    // Gas Stations routes
    Route::controller(GasStationController::class)->prefix('/gas-stations')->name('gas-stations.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/', 'index')->name('index');
        Route::get('/fuel-type/{fuelType}', 'indexByfuelType')->name('index_by_fuel_type');
        Route::get('/status/{status}', 'getByStatus')->name('get_by_status');
        Route::post('/import', 'importGasStations')->name('import');
        Route::post('/import/validate', 'validateImportGasStations')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle_status');
        Route::post('/export', 'exportGasStations')->name('export');
    });

    // Fuel Brands routes
    Route::controller(FuelBrandController::class)->prefix('/fuel-brands')->name('fuel-brands.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/', 'index')->name('index');
        Route::get('/status/{status}', 'getByStatus')->name('get_by_status');
        Route::post('/import', 'importFuelBrands')->name('import');
        Route::post('/import/validate', 'validateImportFuelBrands')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle_status');
        Route::post('/export', 'exportFuelBrands')->name('export');
    });

    // Offices routes
    Route::controller(OfficeController::class)->prefix('/offices')->name('offices.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/', 'index')->name('index');
        Route::get('/status/{status}', 'getByStatus')->name('get_by_status');
        Route::post('/import', 'importOffices')->name('import');
        Route::post('/import/validate', 'validateImportOffices')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle_status');
        Route::post('/export', 'exportOffices')->name('export');
    });

    // Car Washes routes
    Route::controller(CarWashController::class)->prefix('/car-washes')->name('car-washes.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/', 'index')->name('index');
        Route::get('/status/{status}', 'getByStatus')->name('get_by_status');
        Route::post('/import', 'importCarWashes')->name('import');
        Route::post('/import/validate', 'validateImportCarWashes')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle_status');
        Route::post('/export', 'exportCarWashes')->name('export');
    });

    // Service Routes (Admin) - list, show and export
    Route::controller(ServiceRouteController::class)->prefix('/service-routes')->name('service-routes.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/export', 'exportServiceRoutes')->name('export');
        Route::get('/{id}', 'show')->name('show');
    });

    // Maintenance Routes (Admin) - full CRUD + accept/reject/export
    Route::controller(MaintenanceRouteController::class)->prefix('/maintenance-routes')->name('maintenance-routes.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/export', 'exportMaintenanceRoutes')->name('export');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/accept', 'accept')->name('accept');
        Route::post('/{id}/reject', 'reject')->name('reject');
    });

    // Emergencies (Admin) - manage emergency requests
    Route::controller(EmergencyController::class)->prefix('/emergencies')->name('emergencies.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/export', 'exportEmergencies')->name('export');
        Route::post('/{id}/resolve', 'resolve')->name('resolve');
        Route::put('/{id}', 'update')->name('update');
        Route::get('/{id}', 'show')->name('show');
    });

});
