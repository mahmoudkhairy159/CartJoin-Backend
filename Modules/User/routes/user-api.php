<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\User\UserAddressController;
use Modules\User\App\Http\Controllers\User\UserController;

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

    // users routes
    Route::controller(UserController::class)->name('users.')->prefix('/me')->group(function () {
        Route::get('/get', 'get')->name('get');
        Route::post('/update-preferences', 'updatePreferences')->name('updatePreferences');
        Route::post('/update-image', 'updateImage')->name('updateImage');
        Route::post('/update-language', 'updateLanguage')->name('updateLanguage');
        Route::post('/update', 'update')->name('update');
    });
    // users routes

    // Self-service address book (REQ-029-001, REQ-029-002). Owner-scoped: a
    // foreign address id always resolves to 404, never 403 (Constitution I).
    Route::controller(UserAddressController::class)
        ->name('me.addresses.')
        ->prefix('/me/addresses')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::put('/{id}', 'update')->name('update')->whereNumber('id');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
            Route::post('/{id}/set-default-shipping', 'setDefaultShipping')->name('set-default-shipping')->whereNumber('id');
            Route::post('/{id}/set-default-billing', 'setDefaultBilling')->name('set-default-billing')->whereNumber('id');
        });

});
