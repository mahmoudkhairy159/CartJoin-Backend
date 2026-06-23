<?php

use Illuminate\Support\Facades\Route;
use Modules\Area\App\Http\Controllers\Admin\CityController;
use Modules\Area\App\Http\Controllers\Admin\CountryController;
use Modules\Area\App\Http\Controllers\Admin\StateController;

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

    // Countries routes
    Route::controller(CountryController::class)->prefix('countries')->as('countries.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
    });
    Route::apiResource('countries', CountryController::class);
    // Countries routes

    // States routes
    Route::get('/states/country/{country_id}', [StateController::class, 'getByCountryId'])->name('states.getByCountryId');
    Route::controller(StateController::class)->prefix('states')->as('states.')->group(function () {
        Route::post('/export', 'exportStates')->name('export');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
    });
    Route::apiResource('states', StateController::class);
    // States routes

    // Cities routes
    Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {
        Route::post('/export', 'exportCities')->name('export');
        Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');
        Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');
    });
    Route::controller(CityController::class)->prefix('cities')->as('cities.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
    });
    Route::apiResource('cities', CityController::class);
    // Cities routes

});
