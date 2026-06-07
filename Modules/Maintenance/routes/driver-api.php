<?php

use Illuminate\Support\Facades\Route;
use Modules\Maintenance\App\Http\Controllers\Driver\CarWashController;
use Modules\Maintenance\App\Http\Controllers\Driver\EmergencyController;
use Modules\Maintenance\App\Http\Controllers\Driver\GasStationController;
use Modules\Maintenance\App\Http\Controllers\Driver\MaintenanceRouteController;
use Modules\Maintenance\App\Http\Controllers\Driver\OfficeController;
use Modules\Maintenance\App\Http\Controllers\Driver\ServiceCenterController;
use Modules\Maintenance\App\Http\Controllers\Driver\ServiceRouteController;

Route::prefix('v1')->name('driver-api.')->group(function () {
    // Service Centers routes
    Route::controller(ServiceCenterController::class)->name('service-centers.')->prefix('/service-centers')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nearby', 'nearby')->name('nearby');
        Route::get('/{id}', 'show')->name('show');
    });

    // Gas Stations routes
    Route::controller(GasStationController::class)->name('gas-stations.')->prefix('/gas-stations')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nearby', 'nearby')->name('nearby');
        Route::get('/{id}', 'show')->name('show');
    });

    // Offices routes
    Route::controller(OfficeController::class)->name('offices.')->prefix('/offices')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nearby', 'nearby')->name('nearby');
        Route::get('/{id}', 'show')->name('show');
    });

    // Car Washes routes
    Route::controller(CarWashController::class)->name('car-washes.')->prefix('/car-washes')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nearby', 'nearby')->name('nearby');
        Route::get('/{id}', 'show')->name('show');
    });

    // Service Routes for driver
    Route::controller(ServiceRouteController::class)->name('service-routes.')->prefix('/service-routes')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'start')->name('start');
        Route::post('/{id}/end', 'end')->name('end');
        Route::delete('/{id}', 'cancel')->name('cancel');
    });

    // Maintenance Routes for driver
    Route::controller(MaintenanceRouteController::class)->name('maintenance-routes.')->prefix('/maintenance-routes')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/create-request', 'request')->name('request');
        Route::post('/start/{id}', 'start')->name('start');
        Route::post('/end/{id}', 'end')->name('end');
        Route::delete('/cancel/{id}', 'cancel')->name('cancel');
        Route::get('/{id}', 'show')->name('show');
    });

    // Emergencies for driver
    Route::controller(EmergencyController::class)->name('emergencies.')->prefix('/emergencies')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/trip/{tripId}', 'getByTripId')->name('get_by_trip_id');
        Route::post('/', 'submit')->name('submit');
        Route::get('/{id}', 'show')->name('show');
    });

});
