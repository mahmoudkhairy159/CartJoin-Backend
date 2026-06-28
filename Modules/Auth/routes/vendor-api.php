<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\Vendor\AuthController;
use Modules\Auth\App\Http\Controllers\Vendor\ForgotPasswordController;
use Modules\Auth\App\Http\Controllers\Vendor\ResetPasswordController;

/*
|--------------------------------------------------------------------------
| Vendor Auth API Routes  (prefix: api/vendor  →  full: api/vendor/v1/...)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // ----- Session -----
    Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {
        Route::post('/login', 'login')->name('login');
        Route::post('/logout', 'destroy')->name('logout');
        Route::post('/refresh-token', 'refresh')->name('refresh-token');
        Route::post('/update-info', 'update')->name('update-info');
        Route::get('/get-info', 'get')->name('get-info');
    });

    // ----- Account management (password, FCM, delete) -----
    Route::controller(AuthController::class)->name('auth.')->prefix('/me')->group(function () {
        Route::post('/change-password', 'updatePassword')->name('change-password');
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::delete('/account', 'deleteAccount')->name('delete-account');
    });

    // ----- Forgot password -----
    Route::controller(ForgotPasswordController::class)->group(function () {
        Route::post('/forgot-password', 'forgot')->name('forgot-password');
        Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');
    });

    // ----- Reset password -----
    Route::controller(ResetPasswordController::class)->group(function () {
        Route::post('/reset-password', 'reset')->name('reset');
        Route::post('/verify-otp-code', 'verify')->name('verify');
    });

});
