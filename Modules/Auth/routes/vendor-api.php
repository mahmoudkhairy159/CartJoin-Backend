<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\PushEndpointController;
use Modules\Auth\App\Http\Controllers\Vendor\AuthController;
use Modules\Auth\App\Http\Controllers\Vendor\ForgotPasswordController;
use Modules\Auth\App\Http\Controllers\Vendor\ResetPasswordController;

/*
|--------------------------------------------------------------------------
| Vendor Auth API Routes  (prefix: api/vendor  →  full: api/vendor/v1/...)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {
    Route::delete('/me/fcm-token', [PushEndpointController::class, 'destroy'])
        ->middleware(['auth:vendor-api', 'throttle:30,1'])
        ->defaults('push_guard', 'vendor-api')
        ->name('auth.remove-fcm-token');

    // ----- Session -----
    Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {
        // REQ-026-004 — rate-limit the brute-forceable login endpoint at the
        // route level (per-IP, Laravel's default `throttle:` keying) in
        // addition to the per-model lockout counter.
        // 10/min sits above LOGIN_MAX_ATTEMPTS (5) so account lockout 429 is reachable.
        Route::post('/login', 'login')->middleware('throttle:10,1')->name('login');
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
        // REQ-026-004 — throttle forgot-password + resend to blunt OTP-spam /
        // enumeration-style probing independent of the per-account lockout.
        Route::post('/forgot-password', 'forgot')->middleware('throttle:5,1')->name('forgot-password');
        Route::post('/resend-otp-code', 'resendCode')->middleware('throttle:5,1')->name('forgot-password.resend-otp-code');
    });

    // ----- Reset password -----
    Route::controller(ResetPasswordController::class)->group(function () {
        Route::post('/reset-password', 'reset')->name('reset');
        // REQ-026-004 — throttle OTP-verify (brute-forceable OTP guessing).
        Route::post('/verify-otp-code', 'verify')->middleware('throttle:5,1')->name('verify');
    });

});
