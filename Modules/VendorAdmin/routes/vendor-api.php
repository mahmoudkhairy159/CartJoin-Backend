<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\PermissionsController;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\VendorAdminController;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\VendorAdminInviteController;
use Modules\VendorAdmin\App\Http\Controllers\Vendor\VendorRoleController;

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Vendor staff routes (vendor-scoped; vendor_id resolved from auth context)
    Route::controller(VendorAdminController::class)->name('vendor-staff.')->prefix('/vendor-staff')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        // Existing GET initiates the export. Poll and download are requester-scoped.
        Route::get('/export', 'exportVendorAdmins')->name('export');
        Route::get('/export/{job}/status', 'exportStatus')->whereUuid('job')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExport')->whereUuid('job')->name('export.download');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggle-is-active');
        Route::post('/{id}/transfer-ownership', 'transferOwnership')->whereNumber('id')->name('transfer-ownership');
        Route::post('/import', 'importVendorAdmins')->name('import');
        Route::post('/import/validate', 'validateImportVendorAdmins')->name('import.validate');
    });

    // GAP-001: vendor-team invitation flow. `accept` is unauthenticated
    // (public) — the recipient does not have a vendor-api session yet.
    Route::controller(VendorAdminInviteController::class)->name('vendor-staff-invites.')->prefix('/vendor-staff/invites')->group(function () {
        Route::post('/accept', 'accept')->withoutMiddleware(ResolveVendorTenantMiddleware::class)
            ->middleware('throttle:10,1')->name('accept');
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{id}/resend', 'resend')->name('resend');
        Route::delete('/{id}', 'revoke')->name('revoke');
    });

    // Vendor roles routes. GAP-002: create/update/destroy added on top of the
    // previously read-only portal surface, grant-ceiling gated (SEC-001).
    Route::controller(VendorRoleController::class)->name('vendor-roles.')->prefix('/vendor-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });

});
