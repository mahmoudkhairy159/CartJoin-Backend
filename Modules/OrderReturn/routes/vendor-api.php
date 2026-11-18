<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\App\Http\Controllers\Vendor\OrderReturnController;

/*
|--------------------------------------------------------------------------
| Vendor API Routes — OrderReturn Module
|--------------------------------------------------------------------------
|
| ResolveVendorTenantMiddleware is mounted one level up, on the `api/vendor`
| prefix group in RouteServiceProvider::mapVendorApiRoutes(). It validates
| the `X-Tenant-ID` workspace against an `approved` row in `tenant_vendors`
| (404, not 403) and merges the resolved `tenant_id` into the request, so
| the controller deliberately does not re-check the link.
|
| `inspect` is advisory only — it never writes ReturnRequest.status.
|
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('returns', [OrderReturnController::class, 'index'])
        ->name('returns.index')
        ->middleware('vendorPermission:returns.show');

    Route::get('returns/{return}', [OrderReturnController::class, 'show'])
        ->whereNumber('return')
        ->name('returns.show')
        ->middleware('vendorPermission:returns.show');

    Route::post('returns/{return}/inspect', [OrderReturnController::class, 'inspect'])
        ->whereNumber('return')
        ->name('returns.inspect')
        ->middleware('vendorPermission:returns.inspect');
});
