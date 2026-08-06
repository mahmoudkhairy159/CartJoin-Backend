<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MediaUpload\App\Http\Controllers\User\MediaController;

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

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function (): void {
        Route::post('/presign', 'presign')->name('presign');
        Route::post('/register', 'register')->name('register');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
    });
});
