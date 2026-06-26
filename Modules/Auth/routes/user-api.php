<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\User\AuthController;
use Modules\Auth\App\Http\Controllers\User\ChangePasswordController;
use Modules\Auth\App\Http\Controllers\User\ForgotPasswordController;
use Modules\Auth\App\Http\Controllers\User\PhoneChangeController;
use Modules\Auth\App\Http\Controllers\User\ResetPasswordController;
use Modules\Auth\App\Http\Controllers\User\SocialAuthController;
use Modules\Auth\App\Http\Controllers\User\VerificationController;

/*
|--------------------------------------------------------------------------
| User Auth API Routes  (prefix: api/user  →  full: api/user/v1/...)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::name('users.auth.')->prefix('auth/')->group(function () {

        // ----- Session -----
        Route::post('/login',         [AuthController::class, 'login'])->name('login');
        Route::post('/token/refresh', [AuthController::class, 'refresh'])->name('refresh-token');
        Route::delete('/logout',      [AuthController::class, 'destroy'])->name('logout');

        // ----- Verification -----
        Route::controller(VerificationController::class)->prefix('verification')->group(function () {
            Route::post('/verify', 'verify')->name('verification.verify');
            Route::post('/resend', 'resend')->name('verification.resend');
        });

        // ----- Forgot password -----
        Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {
            Route::post('/',            'forgot')->name('forgot');
            Route::post('/resend-code', 'resend')->name('resend-code');
        });

        // ----- Reset password -----
        Route::controller(ResetPasswordController::class)->prefix('reset-password')->name('reset-password.')->group(function () {
            Route::post('/',            'reset')->name('reset');
            Route::post('/verify-code', 'verify')->name('verify-code');
        });

        // ----- Change password (requires auth) -----
        Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->name('change-password');

        // ----- Phone change (requires auth) -----
        Route::controller(PhoneChangeController::class)->prefix('phone/change')->name('phone-change.')->group(function () {
            Route::post('/request', 'requestOtp')->name('request');
            Route::post('/confirm', 'confirm')->name('confirm');
        });

        // ----- Social login -----
        Route::post('/social-login',                  [SocialAuthController::class, 'socialLogin'])->name('social-login');
        Route::get('/social/{provider}/redirect',     [SocialAuthController::class, 'redirect'])->name('social.redirect');
        Route::get('/social/{provider}/callback',     [SocialAuthController::class, 'callback'])->name('social.callback');

    });

    // ----- Account management (FCM, delete) -----
    Route::controller(AuthController::class)->name('users.')->prefix('/me')->group(function () {
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::delete('/account',        'deleteAccount')->name('deleteAccount');
    });

});
