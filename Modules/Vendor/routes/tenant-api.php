<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Controllers\Tenant\TenantVendorController;
use Modules\Vendor\App\Http\Controllers\Tenant\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\Tenant\VendorPayoutAccountController;

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::prefix('/tenant-vendors/{link}/placements')->name('tenant-vendors.placements.')
        ->middleware(['auth:tenant-api', 'tenantPermission:tenant-vendors.show'])
        ->controller(\Modules\Vendor\App\Http\Controllers\Tenant\SellerPlacementController::class)->group(function (): void {
            Route::get('/', 'index')->whereNumber('link')->name('index');
            Route::post('/', 'store')->whereNumber('link')->middleware('tenantPermission:tenant-vendors.placements-manage')->name('store');
            Route::post('/{placement}/verify', 'verify')->whereNumber(['link', 'placement'])
                ->middleware('tenantPermission:tenant-vendors.placements-verify')->name('verify');
            Route::delete('/{placement}', 'destroy')->whereNumber(['link', 'placement'])
                ->middleware('tenantPermission:tenant-vendors.placements-manage')->name('destroy');
        });

    // Tenant-Vendor marketplace association routes (tenant-scoped).
    Route::controller(TenantVendorController::class)->name('tenant-vendors.')->prefix('/tenant-vendors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/suspend', 'suspend')->name('suspend');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::post('/{id}/pending', 'markPending')->name('pending');
        Route::post('/{id}/commission', 'updateCommission')->name('commission');
        Route::get('/{id}/fulfillment', 'fulfillment')->whereNumber('id')->name('fulfillment');
        Route::put('/{id}/fulfillment', 'updateFulfillment')->whereNumber('id')->name('fulfillment.update');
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
