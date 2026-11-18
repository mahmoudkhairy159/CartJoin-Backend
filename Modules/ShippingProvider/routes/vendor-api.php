<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\Vendor\ShipmentLabelController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — ShippingProvider Module
    |--------------------------------------------------------------------------
    | Vendor admins purchase/list labels for their own sub-order shipments
    | (shipments containing their order items in the active tenant). Dual-scoped
    | tenant_id + vendor_id, plus an approved tenant_vendors link (enforced by
    | the shared ResolveVendorTenantMiddleware mounted on the api/vendor group)
    | and the per-provider vendor_label_purchase_enabled policy flag. Guard:
    | vendor-api.
    |
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {

    // Shipment labels (nested under shipment — mirrors the Tenant surface)
    Route::controller(ShipmentLabelController::class)
        ->name('shipping-labels.')
        ->prefix('/shipments/{shipmentId}/labels')
        ->group(function () {
            Route::get('/', 'index')->name('index')->whereNumber('shipmentId');
            Route::get('/providers', 'providers')->name('providers')->whereNumber('shipmentId');
            Route::post('/', 'store')->name('store')->whereNumber('shipmentId');
        });

});
