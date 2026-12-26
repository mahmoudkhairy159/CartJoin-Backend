<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Area\App\Http\Controllers\User\CityController;
use Modules\Area\App\Http\Controllers\User\CountryController;
use Modules\Area\App\Http\Controllers\User\StateController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Area Module
    |--------------------------------------------------------------------------
    |
    | Public geographic reference data. No authentication required.
    | Supports ?country_id and ?state_id query params for filtering.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    // Countries routes
    Route::controller(CountryController::class)->prefix('area/countries')->name('area.countries.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

    // States routes
    Route::controller(StateController::class)->prefix('area/states')->name('area.states.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/country/{country_id}', 'getByCountryId')->whereNumber('country_id')->name('getByCountryId');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

    // Cities routes
    Route::controller(CityController::class)->prefix('area/cities')->name('area.cities.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/country/{country_id}', 'getByCountryId')->whereNumber('country_id')->name('getByCountryId');
        Route::get('/state/{state_id}', 'getByStateId')->whereNumber('state_id')->name('getByStateId');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
