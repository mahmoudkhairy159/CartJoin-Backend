<?php

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\User\Auth\PhoneChangeController;
use Modules\User\App\Http\Controllers\User\UserController;
use Modules\User\App\Http\Controllers\User\UserNotificationSettingController;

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
        Route::get('/get-test-token', 'getTestToken')->name('getTestToken');
        Route::post('/update-preferences', 'updatePreferences')->name('updatePreferences');
        Route::post('/update-image', 'updateImage')->name('updateImage');
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::post('/update-language', 'updateLanguage')->name('updateLanguage');
        Route::post('/update', 'updateUserRequest')->name('updateUserRequest');
        Route::delete('/logout', 'logout')->name('logout');
        Route::delete('/account', 'deleteAccount')->name('deleteAccount');
    });
    // users routes

    Route::controller(UserNotificationSettingController::class)->name('notificationSettings.')->prefix('users/notification-settings')->group(function () {
        Route::get('/', 'get')->name('get');
        Route::post('/update', 'update')->name('update');
    });

    Route::controller(PhoneChangeController::class)->name('users.phone-change.')->prefix('users/phone/change')->group(function () {
        Route::post('/request', 'requestOtp')->name('request');
        Route::post('/confirm', 'confirm')->name('confirm');
    });
    // users routes

    // Auth routes are now served by Modules/Auth (user-api.php)

});
