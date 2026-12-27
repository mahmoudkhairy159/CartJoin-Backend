<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Vendor\OrderController;

// ResolveVendorTenantMiddleware is mounted one level up, on the `api/vendor`
// prefix group in RouteServiceProvider::mapVendorApiRoutes(). It validates the
// `X-Tenant-ID` workspace against an `approved` row in `tenant_vendors`
// (404, not 403) and merges the resolved `tenant_id` into the request, so the
// controllers deliberately do not re-check the link.
Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])
        ->name('orders.index')
        ->middleware('vendorPermission:orders.show');

    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->whereNumber('id')
        ->name('orders.show')
        ->middleware('vendorPermission:orders.show');

    Route::put('orders/{id}/status', [OrderController::class, 'updateStatus'])
        ->whereNumber('id')
        ->name('orders.update-status')
        ->middleware('vendorPermission:orders.update_status');
});
