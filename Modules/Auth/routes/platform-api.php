<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\Platform\CustomerRegistrationController;
use Modules\Auth\App\Http\Controllers\Platform\CustomerSessionController;

Route::post('registration/challenges', [CustomerRegistrationController::class, 'challenge'])->middleware('throttle:10,1')->name('registration.challenges');
Route::post('register', [CustomerRegistrationController::class, 'register'])->middleware('throttle:10,1')->name('register');
Route::post('forgot-password', [CustomerRegistrationController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('forgot-password');
Route::post('reset-password', [CustomerRegistrationController::class, 'resetPassword'])->middleware('throttle:10,1')->name('reset-password');

Route::post('login', [CustomerSessionController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::middleware('auth:user-api')->group(function (): void {
    Route::get('session', [CustomerSessionController::class, 'show'])->name('session');
    Route::delete('session', [CustomerSessionController::class, 'destroy'])->name('logout');
});
