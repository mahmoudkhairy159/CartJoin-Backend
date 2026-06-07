<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Admin\ColorController;
use Modules\Core\App\Http\Controllers\Admin\ContactMessageController;
use Modules\Core\App\Http\Controllers\Admin\CoreConfigController;
use Modules\Core\App\Http\Controllers\Admin\DashboardController;
use Modules\Core\App\Http\Controllers\Admin\ImportTemplateController;
use Modules\Core\App\Http\Controllers\Admin\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Admin\Reports\ContactMessageReportController;
use Modules\Core\App\Http\Controllers\Admin\SupportTicketController;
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
        Route::get('/driver-terms', 'driverTerms')->name('driver-terms');
        Route::get('/tenant-terms', 'tenantTerms')->name('tenant-terms');
        Route::get('/client-terms', 'clientTerms')->name('client-terms');
    });
    // config routes

    // contact-messages routes
    Route::controller(ContactMessageController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}/update-status', 'updateStatus')->name('updateStatus');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // contact-messages routes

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
    Route::name('reports.')->prefix('/reports')->group(function () {
        // contact-messages
        Route::controller(ContactMessageReportController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
        });
        // contact-messages

    });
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
    Route::controller(SupportTicketController::class)->name('support-tickets.')->prefix('/support-tickets')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
    });
    // support-tickets routes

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
