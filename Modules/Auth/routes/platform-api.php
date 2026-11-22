<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\Platform\CustomerRegistrationController;
use Modules\Auth\App\Http\Controllers\Platform\CustomerSessionController;
use Modules\Auth\App\Http\Controllers\User\CustomerAuthCapabilitiesController;
use Modules\Auth\App\Http\Controllers\User\CustomerSocialLinkController;

Route::get('social-links/google/callback', [CustomerSocialLinkController::class, 'receive'])
    ->middleware('throttle:10,1')->name('social-links.google.callback');

Route::get('auth-capabilities', CustomerAuthCapabilitiesController::class)->name('auth-capabilities');

Route::post('registration/challenges', [CustomerRegistrationController::class, 'challenge'])->middleware('throttle:10,1')->name('registration.challenges');
Route::post('register', [CustomerRegistrationController::class, 'register'])->middleware('throttle:10,1')->name('register');
Route::post('forgot-password', [CustomerRegistrationController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('forgot-password');
Route::post('reset-password', [CustomerRegistrationController::class, 'resetPassword'])->middleware('throttle:10,1')->name('reset-password');

Route::post('login', [CustomerSessionController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::middleware('auth:user-api')->group(function (): void {
    Route::controller(CustomerSocialLinkController::class)->prefix('social-links/google')
        ->name('social-links.google.')->middleware('throttle:10,1')->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::post('start', 'start')->name('start');
            Route::post('confirm', 'confirm')->name('confirm');
            Route::delete('/', 'unlink')->name('unlink');
        });
    Route::get('session', [CustomerSessionController::class, 'show'])->name('session');
    Route::delete('session', [CustomerSessionController::class, 'destroy'])->name('logout');
    Route::delete('sessions', [CustomerSessionController::class, 'destroyAll'])->middleware('throttle:5,1')->name('logout-everywhere');
    Route::get('sessions', [CustomerSessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions/{session}', [CustomerSessionController::class, 'revoke'])
        ->whereNumber('session')->middleware('throttle:10,1')->name('sessions.revoke');
});
