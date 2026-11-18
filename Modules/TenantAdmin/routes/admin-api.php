<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\TenantAdmin\App\Http\Controllers\Admin\PermissionsController;
use Modules\TenantAdmin\App\Http\Controllers\Admin\TenantAdminController;
use Modules\TenantAdmin\App\Http\Controllers\Admin\TenantRoleController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Tenant Admins routes
    Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('tenant/{tenantId}', 'indexTenantAdmins')->name('indexTenantAdmins');
        Route::post('/export', 'exportTenantAdmins')->name('export');
        Route::get('/export/{job}/status', 'exportStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExported')->name('export.download');
        Route::post('/import', 'importTenantAdmins')->name('import');
        Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        Route::post('/{id}/restore-account', 'restoreTenantAdminAccount')->name('restore-account');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('tenant-permissions.')->prefix('/tenant-permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });

    // Tenant Roles routes
    Route::controller(TenantRoleController::class)->name('tenant-roles.')->prefix('/tenant-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/all', 'getAllWithoutPagination')->name('all');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

});
