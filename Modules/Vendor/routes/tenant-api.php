<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Controllers\Tenant\TenantVendorController;
use Modules\Vendor\App\Http\Controllers\Tenant\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\Tenant\VendorPayoutAccountController;

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Tenant-Vendor marketplace association routes (tenant-scoped).
    Route::controller(TenantVendorController::class)->name('tenant-vendors.')->prefix('/tenant-vendors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/suspend', 'suspend')->name('suspend');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::post('/{id}/pending', 'markPending')->name('pending');
        Route::post('/{id}/commission', 'updateCommission')->name('commission');
    });

    // Vendor addresses (tenant-scoped read-only).
    Route::controller(VendorAddressController::class)->name('vendor-addresses.')->prefix('/vendor-addresses')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

    // Vendor payout accounts (tenant-scoped read-only).
    Route::controller(VendorPayoutAccountController::class)->name('vendor-payout-accounts.')->prefix('/vendor-payout-accounts')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

});
