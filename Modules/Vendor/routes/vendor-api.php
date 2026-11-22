<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Controllers\Vendor\TenantVendorController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorDocumentController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorPayoutAccountController;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Tenant-workspace discovery — deliberately excluded from
    // `ResolveVendorTenantMiddleware` (mounted at the module's route-group
    // level in RouteServiceProvider): this is the endpoint that tells the
    // frontend which `X-Tenant-ID` value(s) it may even send, so it must
    // work with only a valid JWT and no tenant header yet, same as
    // login/refresh/forgot-password on the Auth module.
    Route::controller(TenantVendorController::class)
        ->withoutMiddleware(ResolveVendorTenantMiddleware::class)
        ->name('tenant-workspaces.')
        ->prefix('/tenant-workspaces')
        ->group(function () {
            Route::get('/', 'index')->name('index');
        });

    // Vendor self-service profile (vendor_id resolved from auth context).
    Route::controller(VendorController::class)->name('vendors.')->prefix('/vendors')->group(function () {
        Route::get('/me/commerce', 'workspaceCommerce')->name('commerce');
        Route::get('/me', 'show')->name('show');
        Route::put('/me', 'update')->name('update');
    });

    // Vendor self-service addresses (vendor_id resolved from auth context).
    Route::controller(VendorAddressController::class)->name('vendor-addresses.')->prefix('/vendor-addresses')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
    });

    // Vendor self-service documents (vendor_id resolved from auth context; index/show/store only).
    Route::controller(VendorDocumentController::class)->name('vendor-documents.')->prefix('/vendor-documents')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
    });

    // Vendor self-service payout accounts (vendor_id resolved from auth context).
    Route::controller(VendorPayoutAccountController::class)->name('vendor-payout-accounts.')->prefix('/vendor-payout-accounts')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

});
