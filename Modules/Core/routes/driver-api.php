<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Driver\ColorController;
use Modules\Core\App\Http\Controllers\Driver\CoreConfigController;
use Modules\Core\App\Http\Controllers\Driver\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Driver\SupportTicketController;
use Modules\Core\App\Http\Controllers\Driver\TagController;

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

    // Colors routes
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Colors routes

    // config routes
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/web', 'web')->name('web');
        Route::get('/mobile', 'mobile')->name('mobile');
        Route::get('/terms', 'terms')->name('terms');
    });

    // tags routes
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // tags routes

    // support-tickets routes
    Route::controller(SupportTicketController::class)->name('support-tickets.')->prefix('/support-tickets')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
    });
    // support-tickets routes

    Route::controller(PresignedUploadController::class)
        ->name('presigned-upload.')
        ->prefix('/presigned-upload')
        ->middleware('auth:driver-api')
        ->group(function () {
            Route::post('/', 'generate')->name('generate');
        });
});
