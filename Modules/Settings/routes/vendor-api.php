<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\FeatureAccessController;
use Modules\Settings\App\Http\Controllers\Vendor\SettingController;

/*
|--------------------------------------------------------------------------
| Settings — Vendor API (vendor-api guard)
|--------------------------------------------------------------------------
|
| Read-only (REQ-032-004). The whole group runs Modules\Vendor's
| ResolveVendorTenantMiddleware — mounted in this module's RouteServiceProvider
| — so the active workspace is validated as an APPROVED tenant_vendors row
| before any controller runs; anything else is 404.
|
| No write route exists here, deliberately: vendors read their commercial
| terms, only tenant/platform admins set them.
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::get('feature-access', [FeatureAccessController::class, 'vendor'])
        ->middleware('auth:vendor-api')->name('feature-access.show');

    Route::controller(SettingController::class)
        ->name('settings.')
        ->prefix('/settings')
        ->group(function () {
            Route::get('/tenant-context', 'tenantContext')->name('tenant-context');
        });

});
