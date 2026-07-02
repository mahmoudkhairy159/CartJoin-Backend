<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Admin\ColorController;
use Modules\Core\App\Http\Controllers\Admin\CoreConfigController;
use Modules\Core\App\Http\Controllers\Admin\DashboardController;
use Modules\Core\App\Http\Controllers\Admin\ImportTemplateController;
use Modules\Core\App\Http\Controllers\Admin\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Admin\TagController;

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

Route::prefix('v1')->name('admin-api.')->group(function () {

    // dashboard routes
    Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // dashboard routes

    // config routes
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::get('/tenant-terms', 'tenantTerms')->name('tenant-terms');
        Route::get('/client-terms', 'clientTerms')->name('client-terms');
    });
    // config routes

    // contact-messages routes
    // (moved to the Modules/ContactMessage module)

    // tags routes
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // tags routes

    // reports routes
    // (contact-messages reports moved to the Modules/ContactMessage module)
    // reports routes

    // Colors routes
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // Colors routes

    // support-tickets routes
    // (moved to the Modules/SupportTicket module)

    // import-templates routes
    Route::controller(ImportTemplateController::class)->name('import-templates.')->prefix('/import-templates')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{key}', 'download')->name('download');
    });
    // import-templates routes

    Route::controller(PresignedUploadController::class)
        ->name('presigned-upload.')
        ->prefix('/presigned-upload')
        ->middleware('auth:admin-api')
        ->group(function () {
            Route::post('/', 'generate')->name('generate');
        });
});
