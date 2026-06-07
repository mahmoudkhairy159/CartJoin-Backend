<?php

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\Api\Auth\ChangePasswordController;
use Modules\User\App\Http\Controllers\Api\Auth\ForgotPasswordController;
use Modules\User\App\Http\Controllers\Api\Auth\LoginController;
use Modules\User\App\Http\Controllers\Api\Auth\LogoutController;
use Modules\User\App\Http\Controllers\Api\Auth\PhoneChangeController;
use Modules\User\App\Http\Controllers\Api\Auth\ResetPasswordController;
use Modules\User\App\Http\Controllers\Api\Auth\SocialAuthController;
use Modules\User\App\Http\Controllers\Api\Auth\VerificationController;
use Modules\User\App\Http\Controllers\Api\UserController;
use Modules\User\App\Http\Controllers\Api\UserNotificationSettingController;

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
        Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');
        Route::get('/get-test-token', 'getTestToken')->name('getTestToken');
        Route::get('/parents', 'getUserParents')->name('getUserParents');
        Route::get('/children', 'getUserChildren')->name('getUserChildren');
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

    // auth routes

    Route::name('users.auth.')->prefix('auth/')->group(function () {

        Route::controller(LoginController::class)->group(function () {
            Route::post('/login', 'login')->name('login');
            Route::post('/token/refresh', 'refresh')->name('refresh-token');
        });
        Route::delete('/logout', [LogoutController::class, 'logout'])->name('logout');

        Route::controller(VerificationController::class)->prefix('verification')->group(function () {
            Route::post('/verify', 'verify')->name('verification.verify');
            Route::post('/resend', 'resend')->name('verification.resend');
        });

        Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {
            Route::post('/', 'forgot')->name('forgot');
            Route::post('/resend-code', 'resend')->name('resend-code');
        });

        Route::controller(ResetPasswordController::class)->prefix('reset-password')->name('reset-password.')->group(function () {
            Route::post('/', 'reset')->name('reset');
            Route::post('/verify-code', 'verify')->name('verify-code');
        });
        // Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('reset');
        Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->name('change-password');
        // Enhanced social login routes

        // Social login/register via provider token (mobile/web clients)
        Route::post('/social-login', [SocialAuthController::class, 'socialLogin'])->name('social-login');

        // Optional: Socialite web-based OAuth flow (for browser clients)
        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
        Route::get('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');
    });
    // auth routes

});
