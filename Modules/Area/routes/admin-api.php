<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Area\App\Http\Controllers\Admin\CityController;
use Modules\Area\App\Http\Controllers\Admin\CountryController;
use Modules\Area\App\Http\Controllers\Admin\StateController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Area Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Countries routes
    Route::controller(CountryController::class)->prefix('area/countries')->name('area.countries.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportCountries')->name('export');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('area/countries', CountryController::class)->whereNumber('country')->names([
        'index' => 'area.countries.index',
        'store' => 'area.countries.store',
        'show' => 'area.countries.show',
        'update' => 'area.countries.update',
        'destroy' => 'area.countries.destroy',
    ]);

    // States routes
    Route::controller(StateController::class)->prefix('area/states')->name('area.states.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportStates')->name('export');
        Route::get('/country/{country_id}', 'getByCountryId')->whereNumber('country_id')->name('getByCountryId');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('area/states', StateController::class)->whereNumber('state')->names([
        'index' => 'area.states.index',
        'store' => 'area.states.store',
        'show' => 'area.states.show',
        'update' => 'area.states.update',
        'destroy' => 'area.states.destroy',
    ]);

    // Cities routes
    Route::controller(CityController::class)->prefix('area/cities')->name('area.cities.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportCities')->name('export');
        Route::get('/country/{country_id}', 'getByCountryId')->whereNumber('country_id')->name('getByCountryId');
        Route::get('/state/{state_id}', 'getByStateId')->whereNumber('state_id')->name('getByStateId');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('area/cities', CityController::class)->whereNumber('city')->names([
        'index' => 'area.cities.index',
        'store' => 'area.cities.store',
        'show' => 'area.cities.show',
        'update' => 'area.cities.update',
        'destroy' => 'area.cities.destroy',
    ]);

});
