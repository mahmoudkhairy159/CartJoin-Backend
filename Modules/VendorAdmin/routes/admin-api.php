<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\VendorAdmin\App\Http\Controllers\Admin\PermissionsController;
use Modules\VendorAdmin\App\Http\Controllers\Admin\VendorAdminController;
use Modules\VendorAdmin\App\Http\Controllers\Admin\VendorRoleController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Vendor Admins routes
    Route::controller(VendorAdminController::class)->name('vendor-admins.')->prefix('/vendor-admins')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/vendor/{vendorId}', 'indexVendorAdmins')->name('indexVendorAdmins');
        Route::post('/export', 'exportVendorAdmins')->name('export');
        Route::get('/export/{job}/status', 'exportStatus')->whereUuid('job')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExport')->whereUuid('job')->name('export.download');
        Route::post('/import', 'importVendorAdmins')->name('import');
        Route::post('/import/validate', 'validateImportVendorAdmins')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggle-is-active');
        Route::post('/{id}/restore-account', 'restoreVendorAdminAccount')->name('restore-account');
        Route::get('/{id}', 'show')->name('show');
    });

    // Vendor Roles routes
    Route::controller(VendorRoleController::class)->name('vendor-roles.')->prefix('/vendor-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/all', 'getAllWithoutPagination')->name('all');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('vendor-permissions.')->prefix('/vendor-permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
