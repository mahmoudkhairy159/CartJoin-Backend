<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Tenant\ColorController;
use Modules\Core\App\Http\Controllers\Tenant\CoreConfigController;
use Modules\Core\App\Http\Controllers\Tenant\DashboardController;
use Modules\Core\App\Http\Controllers\Tenant\ImportTemplateController;
use Modules\Core\App\Http\Controllers\Tenant\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Tenant\TagController;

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

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // dashboard routes
    Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // dashboard routes
    // config routes
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/web', 'web')->name('web');
        Route::get('/mobile', 'mobile')->name('mobile');
        Route::get('/terms', 'terms')->name('terms');
        Route::get('/client-terms', 'clientTerms')->name('client-terms');

    });
    // config routes

    // Colors routes
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Colors routes

    // tags routes
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // tags routes

    // import-templates routes (tenant)
    Route::controller(ImportTemplateController::class)->name('import-templates.')->prefix('/import-templates')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{key}', 'download')->name('download');
    });
    // import-templates routes

    Route::controller(PresignedUploadController::class)
        ->name('presigned-upload.')
        ->prefix('/presigned-upload')
        ->middleware('auth:tenant-api')
        ->group(function () {
            Route::post('/', 'generate')->name('generate');
        });
});
