<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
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
        // `exportVendorAdmins()` is a synchronous, read-only export
        // (`handleExport()` streams the file directly) — GET, and registered
        // before the `/{id}` show route, matching every other sync-export
        // route in this codebase (Area, Brand, Faqs, Category, Tax, ...) and
        // the frontend's `downloadSyncExport()` contract, which always issues
        // a GET. A POST here (the previous verb) was silently swallowed by
        // `GET /{id}` for the vendor dashboard's GET-based export button,
        // resolving `$id = 'export'` and 500ing on the int type-hint.
        Route::get('/export', 'exportVendorAdmins')->name('export');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggle-is-active');
        Route::post('/import', 'importVendorAdmins')->name('import');
        Route::post('/import/validate', 'validateImportVendorAdmins')->name('import.validate');
    });

    // GAP-001: vendor-team invitation flow. `accept` is unauthenticated
    // (public) — the recipient does not have a vendor-api session yet.
    Route::controller(VendorAdminInviteController::class)->name('vendor-staff-invites.')->prefix('/vendor-staff/invites')->group(function () {
        Route::post('/accept', 'accept')->name('accept');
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
