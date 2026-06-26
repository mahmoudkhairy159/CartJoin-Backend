<?php

use Illuminate\Support\Facades\Route;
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
        Route::post('/update', 'updateUserRequest')->name('updateUserRequest');
        Route::delete('/logout', 'logout')->name('logout');
    });
    // users routes


    // Auth routes are served by Modules/Auth (user-api.php)

});
