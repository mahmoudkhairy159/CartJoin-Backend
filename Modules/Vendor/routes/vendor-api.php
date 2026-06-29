<?php

use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorAddressController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorDocumentController;
use Modules\Vendor\App\Http\Controllers\Vendor\VendorPayoutAccountController;

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Vendor self-service profile (vendor_id resolved from auth context).
    Route::controller(VendorController::class)->name('vendors.')->prefix('/vendors')->group(function () {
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
