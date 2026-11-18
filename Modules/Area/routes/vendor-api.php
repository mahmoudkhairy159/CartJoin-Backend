<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Area\App\Http\Controllers\Vendor\CityController;
use Modules\Area\App\Http\Controllers\Vendor\CountryController;
use Modules\Area\App\Http\Controllers\Vendor\StateController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Area Module
    |--------------------------------------------------------------------------
    |
    | Read-only geographic reference data for authenticated vendor admins.
    | All results are scoped to active records only.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Countries routes
    Route::controller(CountryController::class)->prefix('area/countries')->name('area.countries.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

    // States routes
    Route::controller(StateController::class)->prefix('area/states')->name('area.states.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');
        Route::get('/{id}', 'show')->name('show');
    });

    // Cities routes
    Route::controller(CityController::class)->prefix('area/cities')->name('area.cities.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');
        Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');
        Route::get('/{id}', 'show')->name('show');
    });

});
