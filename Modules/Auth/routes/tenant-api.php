<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\Tenant\AuthController;
use Modules\Auth\App\Http\Controllers\Tenant\ForgotPasswordController;
use Modules\Auth\App\Http\Controllers\Tenant\ResetPasswordController;

/*
|--------------------------------------------------------------------------
| Tenant Auth API Routes  (prefix: api/tenant  →  full: api/tenant/v1/...)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // ----- Session -----
    Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {
        Route::post('/login',           'create')->name('login');
        Route::post('/logout',          'destroy')->name('logout');
        Route::post('/refresh-token',   'refresh')->name('refresh-token');
        Route::post('/update-info',     'update')->name('update-info');
        Route::get('/get-info',         'get')->name('get-info');
        Route::post('/update-fcm-token','setFcmToken')->name('setFcmToken');
        Route::get('/get-test-token',   'getTestToken')->name('getTestToken');
        Route::delete('/account',       'deleteAccount')->name('delete-account');
    });

    Route::post('/change-password', [AuthController::class, 'updatePassword'])->name('change-password');

    // ----- Forgot password -----
    Route::controller(ForgotPasswordController::class)->group(function () {
        Route::post('/forgot-password', 'forgot')->name('forgot-password');
        Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');
    });

    // ----- Reset password -----
    Route::controller(ResetPasswordController::class)->group(function () {
        Route::post('/reset-password',  'reset')->name('reset');
        Route::post('/verify-otp-code', 'verify')->name('verify');
    });

});
