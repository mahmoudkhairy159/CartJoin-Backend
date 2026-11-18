<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\TenantAdmin\App\Http\Controllers\Tenant\PermissionsController;
use Modules\TenantAdmin\App\Http\Controllers\Tenant\TenantAdminController;
use Modules\TenantAdmin\App\Http\Controllers\Tenant\TenantRoleController;

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Roles routes
    Route::controller(TenantRoleController::class)->name('roles.')->prefix('/tenant-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/all', 'getAllWithoutPagination')->name('getAllWithoutPagination');
        // GAP-001: Tenant Owner/Admin can create and manage their own roles.
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
    });

    // Tenant Admins routes
    Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        // PERF-001: queued export, poll for status/download (mirrors users/export).
        Route::post('/export', 'exportTenantAdmins')->name('export');
        Route::get('/export/{job}/status', 'exportStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExported')->name('export.download');
        Route::post('/import', 'importTenantAdmins')->name('import');
        Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
