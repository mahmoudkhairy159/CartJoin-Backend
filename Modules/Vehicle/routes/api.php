<?php

use Illuminate\Support\Facades\Route;
use Modules\Vehicle\App\Http\Controllers\Api\SpecialOptionController;
use Modules\Vehicle\App\Http\Controllers\Api\VehicleBrandController;
use Modules\Vehicle\App\Http\Controllers\Api\VehicleController;
use Modules\Vehicle\App\Http\Controllers\Api\VehicleModelController;
use Modules\Vehicle\App\Http\Controllers\Api\VehicleModelTypeController;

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

Route::prefix('v1')->name('user-api.')->group(function () {

    // Vehicle Brands routes
    Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');
    });
    // Vehicle Brands routes

    // Vehicle Models routes
    Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');
    });
    // Vehicle Models routes

    // Vehicle Model Types routes
    Route::controller(VehicleModelTypeController::class)->name('vehicle_model_types.')->prefix('/vehicle-model-types')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/model/{model_id}', 'getByModelId')->name('getByModelId');
    });
    // Vehicle Model Types routes

    // Special Options routes
    Route::controller(SpecialOptionController::class)->name('special_options.')->prefix('/special-options')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });
    // Special Options routes

    // Vehicle Official routes
    Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/{id}/models', 'getModelsFromOfficial')->name('getModelsFromOfficial');
        Route::get('/models/{id}/types', 'getModelsTypesFromOfficial')->name('getModelsTypesFromOfficial');
    });
    // Vehicle Official routes

});
