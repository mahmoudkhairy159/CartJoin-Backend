<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Refund\App\Http\Controllers\Vendor\RefundController;

/*
|--------------------------------------------------------------------------
| Vendor API Routes — Refund Module
|--------------------------------------------------------------------------
|
| ResolveVendorTenantMiddleware is mounted one level up, on the `api/vendor`
| prefix group in RouteServiceProvider::mapVendorApiRoutes(). It validates
| the `X-Tenant-ID` workspace against an `approved` row in `tenant_vendors`
| (404, not 403) and merges the resolved `tenant_id` into the request, so
| the controller deliberately does not re-check the link.
|
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('refunds', [RefundController::class, 'index'])
        ->name('refunds.index')
        ->middleware('vendorPermission:refunds.show');

    Route::get('refunds/{refund}', [RefundController::class, 'show'])
        ->whereNumber('refund')
        ->name('refunds.show')
        ->middleware('vendorPermission:refunds.show');
});
