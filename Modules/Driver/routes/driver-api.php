<?php

use Illuminate\Support\Facades\Route;
use Modules\Driver\App\Http\Controllers\Driver\Auth\ChangePasswordController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\ForgotPasswordController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\LoginController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\LogoutController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\PhoneChangeController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\ResetPasswordController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\SocialAuthController;
use Modules\Driver\App\Http\Controllers\Driver\Auth\VerificationController;
use Modules\Driver\App\Http\Controllers\Driver\DriverController;
use Modules\Driver\App\Http\Controllers\Driver\DriverNotificationSettingController;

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

    // drivers routes (protected with session middleware)
    Route::middleware(['auth:driver-api', 'driver.session'])->controller(DriverController::class)->name('drivers.')->prefix('/me')->group(function () {
        Route::get('/get', 'get')->name('get');
        Route::get('/vehicle', 'getVehicle')->name('getVehicle');
        Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');
        Route::post('/update-image', 'updateImage')->name('updateImage');
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::post('/update-language', 'updateLanguage')->name('updateLanguage');
        Route::post('/update-theme', 'updateTheme')->name('updateTheme');
        Route::post('/update', 'updateDriverRequest')->name('updateDriverRequest');
    });

    // Test token endpoint (auth only, no session enforcement)
    Route::middleware('auth:driver-api')->controller(DriverController::class)->prefix('/me')->group(function () {
        Route::get('/get-test-token', 'getTestToken')->name('drivers.getTestToken');
    });

    Route::middleware(['auth:driver-api', 'driver.session'])->controller(DriverNotificationSettingController::class)->name('notificationSettings.')->prefix('me/notification-settings')->group(function () {
        Route::get('/', 'get')->name('get');
        Route::post('/update', 'update')->name('update');
    });

    Route::controller(PhoneChangeController::class)->name('drivers.phone-change.')->prefix('drivers/phone/change')->group(function () {
        Route::post('/request', 'requestOtp')->middleware('auth:driver-api')->name('request');
        Route::post('/confirm', 'confirm')->middleware('auth:driver-api')->name('confirm');
    });

    // auth routes

    Route::name('drivers.auth.')->prefix('/auth')->group(function () {

        Route::controller(LoginController::class)->group(function () {
            Route::post('/login', 'login')->name('login');
            Route::post('/token/refresh', 'refresh')->middleware('auth:driver-api')->name('refresh-token');
            Route::delete('/account', 'deleteAccount')->middleware(['auth:driver-api', 'driver.session'])->name('delete-account');
        });
        Route::delete('/logout', [LogoutController::class, 'logout'])->middleware('auth:driver-api')->name('logout');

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
        Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->middleware(['auth:driver-api', 'driver.session'])->name('change-password');
        // Enhanced social login routes

        // Social login/register via provider token (mobile/web clients)
        Route::post('/social-login', [SocialAuthController::class, 'socialLogin'])->name('social-login');

        // Optional: Socialite web-based OAuth flow (for browser clients)
        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
        Route::get('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');
    });
    // auth routes

});
