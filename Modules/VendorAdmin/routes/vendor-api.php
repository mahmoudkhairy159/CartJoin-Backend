<?php

use Illuminate\Support\Facades\Route;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\PermissionsController;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\VendorAdminController;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\VendorRoleController;

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Vendor staff routes (vendor-scoped; vendor_id resolved from auth context)
    Route::controller(VendorAdminController::class)->name('vendor-staff.')->prefix('/vendor-staff')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggle-is-active');
        Route::post('/export', 'exportVendorAdmins')->name('export');
        Route::post('/import', 'importVendorAdmins')->name('import');
        Route::post('/import/validate', 'validateImportVendorAdmins')->name('import.validate');
    });

    // Vendor roles routes (read-only from the portal)
    Route::controller(VendorRoleController::class)->name('vendor-roles.')->prefix('/vendor-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
