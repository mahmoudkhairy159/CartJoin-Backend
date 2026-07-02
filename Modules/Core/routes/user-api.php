<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\User\ColorController;
use Modules\Core\App\Http\Controllers\User\CoreConfigController;
use Modules\Core\App\Http\Controllers\User\PresignedUploadController;
use Modules\Core\App\Http\Controllers\User\TagController;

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

    // config routes
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/web', 'web')->name('web');
        Route::get('/mobile', 'mobile')->name('mobile');
        Route::get('/terms', 'terms')->name('terms');
    });
    // config routes

    // tags routes
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // tags routes

    // Colors routes
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Colors routes
    // contact-messages routes
    // (moved to the Modules/ContactMessage module)

    // support-tickets routes
    // (moved to the Modules/SupportTicket module)

    Route::controller(PresignedUploadController::class)
        ->name('presigned-upload.')
        ->prefix('/presigned-upload')
        ->middleware('auth:user-api')
        ->group(function () {
            Route::post('/', 'generate')->name('generate');
        });

});
