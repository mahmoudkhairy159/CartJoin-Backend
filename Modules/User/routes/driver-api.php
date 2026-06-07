<?php

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\Driver\UserController;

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

Route::prefix('v1')->name('driver-api.')->group(function () {



    //users routes
    Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');

    });
    //users  routes

});
