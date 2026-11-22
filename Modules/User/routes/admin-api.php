<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\Admin\CustomerDuplicateCaseController;
use Modules\User\App\Http\Controllers\Admin\CustomerAccountDispositionController;
use Modules\User\App\Http\Controllers\Admin\UserController;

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
    Route::post('users/{id}/erase', [CustomerAccountDispositionController::class, 'erase'])->whereNumber('id')
        ->middleware(['auth:admin-api', 'permission:users.erase', 'throttle:5,1'])->name('users.erase');
    Route::post('users/duplicate-cases/{case}/resolve', [CustomerAccountDispositionController::class, 'merge'])->whereNumber('case')
        ->middleware(['auth:admin-api', 'permission:users.merge', 'throttle:5,1'])->name('users.duplicate-cases.resolve');
    Route::post('users/duplicate-cases/preview', CustomerDuplicateCaseController::class)
        ->middleware(['auth:admin-api', 'permission:users.duplicate_review', 'throttle:10,1'])
        ->name('users.duplicate-cases.preview');

    // users routes
    Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {
        // Export/Import routes (PERF-001: queued jobs, poll for status/download)
        Route::post('/export', 'exportUsers')->name('export');
        Route::get('/export/{job}/status', 'exportUsersStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExportedUsers')->name('export.download');
        Route::post('/import', 'importUsers')->name('import');
        Route::post('/import/validate', 'validateImportUsers')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
    });
    Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
        Route::post('/', 'store')->name('store');
        Route::post('/{id}/invite', 'invite')->whereNumber('id')->middleware('throttle:10,1')->name('invite');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::post('/{id}/restore-account', 'restoreUserAccount')->name('restore-account');
        Route::get('/{id}/closure', 'closedAccount')->whereNumber('id')->middleware('throttle:10,1')->name('closure');
    });
    // users  routes

});
