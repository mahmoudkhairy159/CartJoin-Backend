<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\BostaRemittanceController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\BostaStatementController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\BostaReturnPickupController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\BostaBookingController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\DhlTrackingController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\ProviderRateQuoteController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\ShipmentLabelController;
use Modules\ShippingProvider\App\Http\Controllers\Tenant\TenantShippingProviderController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::controller(BostaReturnPickupController::class)->name('bosta-return-pickups.')
        ->prefix('returns/{return}/bosta-pickup')->whereNumber('return')->group(function (): void {
            Route::get('/', 'show')->middleware('tenantPermission:returns.show')->name('show');
            Route::post('/', 'queue')->middleware(['tenantPermission:returns.update', 'tenantPermission:shipping-labels.create'])
                ->name('queue');
            Route::post('/recover', 'recover')->middleware(['tenantPermission:returns.update', 'tenantPermission:shipping-labels.create'])
                ->name('recover');
            Route::post('/withdraw', 'withdraw')->middleware(['tenantPermission:returns.update', 'tenantPermission:shipping-labels.create'])
                ->name('withdraw');
        });

    Route::controller(BostaRemittanceController::class)->name('bosta-remittances.')
        ->prefix('shipping-providers/bosta/remittances')
        ->middleware('tenantPermission:shipping-providers.reconcile-cod')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'import')->name('import');
            Route::post('/{line}/retry', 'retry')->whereNumber('line')->name('retry');
        });
    Route::controller(BostaStatementController::class)->name('bosta-statements.')
        ->prefix('shipping-providers/bosta/statements')
        ->middleware('tenantPermission:shipping-providers.reconcile-cod')->group(function (): void {
            Route::post('/preview', 'preview')->name('preview');
            Route::post('/', 'import')->name('import');
            Route::post('/{batch}/recheck', 'recheck')->whereNumber('batch')->name('recheck');
        });
    Route::controller(BostaBookingController::class)->prefix('shipments/{shipment}/bosta-booking')
        ->name('bosta-bookings.')->group(function (): void {
            Route::get('/', 'show')->whereNumber('shipment')->middleware('tenantPermission:shipping-labels.show')->name('show');
            Route::post('/', 'store')->whereNumber('shipment')->middleware('tenantPermission:shipping-labels.create')->name('store');
            Route::post('/recover', 'recover')->whereNumber('shipment')->middleware('tenantPermission:shipping-labels.create')->name('recover');
            Route::post('/withdraw', 'withdraw')->whereNumber('shipment')->middleware('tenantPermission:shipping-labels.create')->name('withdraw');
            Route::get('/waybill', 'waybill')->whereNumber('shipment')->middleware('tenantPermission:shipping-labels.show')->name('waybill');
        });

    Route::get('shipments/{shipment}/shipping-costs', [ProviderRateQuoteController::class, 'shipmentCosts'])
        ->whereNumber('shipment')
        ->middleware(['tenantPermission:shipments.show', 'tenantPermission:shipping-rate-quotes.show'])
        ->name('shipping-rate-quotes.shipment-costs');

    Route::get('shipments/{shipment}/labels/{label}/dhl-tracking', DhlTrackingController::class)
        ->whereNumber(['shipment', 'label'])
        ->middleware(['tenantPermission:shipments.show', 'tenantPermission:shipping-labels.show', 'throttle:12,1'])
        ->name('shipping-labels.dhl-tracking');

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
