<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Controllers\Admin\TenantVendorController;
use Modules\Vendor\App\Http\Controllers\Admin\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\Admin\VendorController;
use Modules\Vendor\App\Http\Controllers\Admin\VendorDocumentController;
use Modules\Vendor\App\Http\Controllers\Admin\VendorPayoutAccountController;

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::prefix('seller-applications')->name('seller-applications.')
        ->middleware(['auth:admin-api', 'permission:vendors.create'])
        ->controller(\Modules\Vendor\App\Http\Controllers\SellerApplicationController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/{reference}/review', 'review')->whereUuid('reference')->name('review');
        });

    // Vendors routes
    Route::controller(VendorController::class)->name('vendors.')->prefix('/vendors')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/export', 'exportVendors')->name('export');
        Route::get('/export/{job}/status', 'exportVendorsStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExportedVendors')->name('export.download');
        Route::post('/import', 'importVendors')->name('import');
        Route::post('/import/validate', 'validateImportVendors')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggle-is-active');
        Route::get('/{id}', 'show')->name('show');
    });

    // Tenant-Vendor marketplace association routes
    Route::controller(TenantVendorController::class)->name('tenant-vendors.')->prefix('/tenant-vendors')->group(function () {
        Route::get('', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/suspend', 'suspend')->name('suspend');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::post('/{id}/pending', 'markPending')->name('pending');
        Route::post('/{id}/commission', 'updateCommission')->name('commission');
    });

    // Vendor addresses routes (platform-admin CRUD)
    Route::controller(VendorAddressController::class)->name('vendor-addresses.')->prefix('/vendor-addresses')->group(function () {
        Route::get('', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
    });

    // Vendor documents routes (platform-admin CRUD + approve/reject)
    Route::controller(VendorDocumentController::class)->name('vendor-documents.')->prefix('/vendor-documents')->group(function () {
        Route::get('', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/reject', 'reject')->name('reject');
    });

    // Vendor payout accounts routes (platform-admin CRUD + verify/unverify)
    Route::controller(VendorPayoutAccountController::class)->name('vendor-payout-accounts.')->prefix('/vendor-payout-accounts')->group(function () {
        Route::get('', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/verify', 'verify')->name('verify');
        Route::post('/{id}/unverify', 'unverify')->name('unverify');
    });

});
