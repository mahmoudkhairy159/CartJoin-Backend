<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Admin\ColorController;
use Modules\Core\App\Http\Controllers\Admin\QueueOperationController;
use Modules\Core\App\Http\Controllers\Admin\CoreConfigController;
use Modules\Core\App\Http\Controllers\Admin\ImportTemplateController;
use Modules\Core\App\Http\Controllers\Admin\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Admin\TagController;
use Modules\Settings\App\Http\Controllers\SettingsHistoryController;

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

    Route::get('queue-operations', QueueOperationController::class)
        ->middleware(['auth:admin-api', 'permission:queue-operations.show'])->name('queue-operations.index');

    // config routes
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::get('/tenant-terms', 'tenantTerms')->name('tenant-terms');
        Route::get('/client-terms', 'clientTerms')->name('client-terms');
    });
    Route::prefix('configs/history')->name('configs.history.')->middleware('auth:admin-api')->group(function (): void {
        Route::get('/', [SettingsHistoryController::class, 'index'])->middleware('permission:configs.show')->defaults('settings_group', 'core')->name('index');
        Route::post('/{change}/restore', [SettingsHistoryController::class, 'restore'])->whereNumber('change')->middleware('permission:configs.update')->defaults('settings_group', 'core')->name('restore');
    });
    // config routes

    // tags routes
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });
    // tags routes

    // Colors routes
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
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
