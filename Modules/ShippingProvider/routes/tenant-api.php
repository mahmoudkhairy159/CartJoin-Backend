<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\ProviderRateQuoteController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\ShipmentLabelController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\TenantShippingProviderController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {

    // Tenant-enabled providers + credentials
    Route::controller(TenantShippingProviderController::class)
        ->name('shipping-providers.')
        ->prefix('/shipping-providers')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/available', 'available')->name('available');
            Route::post('/{providerId}/enable', 'enable')->name('enable')->whereNumber('providerId');
            Route::put('/{providerId}/credentials', 'credentials')->name('credentials')->whereNumber('providerId');
            Route::put('/{providerId}/vendor-label-policy', 'vendorLabelPolicy')->name('vendor-label-policy')->whereNumber('providerId');
            Route::post('/{providerId}/activate', 'activate')->name('activate')->whereNumber('providerId');
            Route::post('/{providerId}/deactivate', 'deactivate')->name('deactivate')->whereNumber('providerId');
            Route::delete('/{providerId}', 'destroy')->name('destroy')->whereNumber('providerId');
        });

    // Manual rate quotes
    Route::controller(ProviderRateQuoteController::class)
        ->name('shipping-rate-quotes.')
        ->prefix('/shipping-rate-quotes')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        });

    // Shipment labels (nested under shipment)
    Route::controller(ShipmentLabelController::class)
        ->name('shipping-labels.')
        ->prefix('/shipments/{shipmentId}/labels')
        ->group(function () {
            Route::get('/', 'index')->name('index')->whereNumber('shipmentId');
            Route::get('/providers', 'providers')->name('providers')->whereNumber('shipmentId');
            Route::post('/', 'store')->name('store')->whereNumber('shipmentId');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber(['shipmentId', 'id']);
        });

});
