<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Admin\App\Http\Controllers\AdminController;
use Modules\Admin\App\Http\Controllers\PermissionsController;
use Modules\Admin\App\Http\Controllers\RoleController;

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
    // Auth routes are now served by Modules/Auth (admin-api.php)

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Permissions routes

    // Roles routes
    Route::controller(RoleController::class)->name('roles.')->prefix('/roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/list', 'getAllWithoutPagination')->name('getAllWithoutPagination');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // Roles routes

    // Admins routes
    Route::controller(AdminController::class)->name('admins.')->prefix('/admins')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        Route::post('/{id}/reactivate', 'reactivateAdmin')->name('reactivate');
        Route::post('/{id}/toggle-status', 'toggleIsActive')->name('toggleIsActive');
        // Export/Import routes (PERF-001: queued jobs, poll for status/download)
        Route::post('/export', 'exportAdmins')->name('export');
        Route::get('/export/{job}/status', 'exportAdminsStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExportedAdmins')->name('export.download');
        Route::post('/import', 'importAdmins')->name('import');
        Route::post('/import/validate', 'validateImportAdmins')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
    });
    // Admins routes

});
