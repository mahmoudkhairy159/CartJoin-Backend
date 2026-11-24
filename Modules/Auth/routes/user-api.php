<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\PushEndpointController;
use Modules\Auth\App\Http\Controllers\Platform\CustomerSessionController;
use Modules\Auth\App\Http\Controllers\User\CustomerSocialLinkController;
use Modules\Auth\App\Http\Controllers\User\AuthController;
use Modules\Auth\App\Http\Controllers\User\CustomerAuthCapabilitiesController;
use Modules\Auth\App\Http\Controllers\User\ChangePasswordController;
use Modules\Auth\App\Http\Controllers\User\ForgotPasswordController;
use Modules\Auth\App\Http\Controllers\User\ContactChangeController;
use Modules\Auth\App\Http\Controllers\User\ResetPasswordController;
use Modules\Auth\App\Http\Controllers\User\SocialAuthController;
use Modules\Auth\App\Http\Controllers\User\VerificationController;

/*
|--------------------------------------------------------------------------
| User Auth API Routes  (prefix: api/user  →  full: api/user/v1/...)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('user-api.')->group(function () {
    Route::delete('/me/fcm-token', [PushEndpointController::class, 'destroy'])
        ->middleware(['auth:user-api', 'throttle:30,1'])
        ->defaults('push_guard', 'user-api')
        ->name('auth.remove-fcm-token');
    Route::get('customer/auth-capabilities', CustomerAuthCapabilitiesController::class)->name('customer.auth-capabilities');

    Route::controller(CustomerSocialLinkController::class)->prefix('me/social-links/google')
        ->name('social-links.google.')->middleware(['auth:user-api', 'throttle:10,1'])->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::post('start', 'start')->name('start');
            Route::post('confirm', 'confirm')->name('confirm');
            Route::delete('/', 'unlink')->name('unlink');
        });

    Route::name('users.auth.')->prefix('auth/')->group(function () {

        // ----- Session -----
        // REQ-026-004 — rate-limit the brute-forceable login endpoint at the
        // route level (per-IP, Laravel's default `throttle:` keying) in
        // addition to the per-model lockout counter.
        // 10/min sits above LOGIN_MAX_ATTEMPTS (5) so account lockout 429 is reachable.
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
        Route::post('/token/refresh', [AuthController::class, 'refresh'])->name('refresh-token');
        Route::delete('/logout', [AuthController::class, 'destroy'])->name('logout');
        Route::delete('/sessions', [CustomerSessionController::class, 'destroyAll'])
            ->middleware(['auth:user-api', 'throttle:5,1'])->name('logout-everywhere');
        Route::get('/sessions', [CustomerSessionController::class, 'index'])
            ->middleware('auth:user-api')->name('sessions.index');
        Route::delete('/sessions/{session}', [CustomerSessionController::class, 'revoke'])
            ->whereNumber('session')->middleware(['auth:user-api', 'throttle:10,1'])->name('sessions.revoke');

        // ----- Verification -----
        Route::controller(VerificationController::class)->prefix('verification')->group(function () {
            Route::post('/verify', 'verify')->name('verification.verify');
            Route::post('/resend', 'resend')->name('verification.resend');
        });

        // ----- Forgot password -----
        Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {
            // REQ-026-004 — throttle forgot-password + resend to blunt
            // OTP-spam / enumeration-style probing.
            Route::post('/', 'forgot')->middleware('throttle:5,1')->name('forgot');
            Route::post('/resend-code', 'resend')->middleware('throttle:5,1')->name('resend-code');
        });

        // ----- Reset password -----
        Route::controller(ResetPasswordController::class)->prefix('reset-password')->name('reset-password.')->group(function () {
            Route::post('/', 'reset')->middleware('throttle:10,1')->name('reset');
            // REQ-026-004 — throttle OTP-verify (brute-forceable OTP guessing).
            Route::post('/verify-code', 'verify')->middleware('throttle:5,1')->name('verify-code');
        });

        // ----- Change password (requires auth) -----
        Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->name('change-password');

        // ----- Phone change (requires auth) -----
        Route::controller(ContactChangeController::class)->prefix('phone/change')->name('phone-change.')->group(function () {
            Route::post('/request', 'requestOtp')->middleware('throttle:5,1')->name('request');
            Route::post('/confirm', 'confirm')->middleware('throttle:5,1')->name('confirm');
        });
        Route::controller(ContactChangeController::class)->prefix('email/change')->name('email-change.')->group(function () {
            Route::post('/request', 'requestEmailOtp')->middleware('throttle:5,1')->name('request');
            Route::post('/confirm', 'confirmEmail')->middleware('throttle:5,1')->name('confirm');
        });

        // ----- Social login -----
        Route::post('/social-login', [SocialAuthController::class, 'unavailable'])->name('social-login');
        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'unavailable'])->name('social.redirect');
        Route::get('/social/{provider}/callback', [SocialAuthController::class, 'unavailable'])->name('social.callback');

    });

    // ----- Account management (FCM, delete) -----
    Route::controller(AuthController::class)->name('users.')->prefix('/me')->group(function () {
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::delete('/account', 'deleteAccount')->middleware('throttle:5,1')->name('deleteAccount');
    });

});
