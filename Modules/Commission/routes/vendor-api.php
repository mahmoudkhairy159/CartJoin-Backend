<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Commission\App\Http\Controllers\Vendor\CommissionAdjustmentController;
use Modules\Commission\App\Http\Controllers\Vendor\CommissionController;

/*
|--------------------------------------------------------------------------
| Vendor API Routes — Commission Module (READ-ONLY)
|--------------------------------------------------------------------------
|
| Vendor admins view their own commissions and adjustments within the
| currently selected tenant workspace (X-Tenant-ID, resolved by
| ResolveVendorTenantMiddleware). There are NO write routes on this surface
| by construction.
|
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('commissions', [CommissionController::class, 'index'])->name('commissions.index');
    Route::get('commissions/{commission}', [CommissionController::class, 'show'])
        ->whereNumber('commission')
        ->name('commissions.show');

    Route::get('commission-adjustments', [CommissionAdjustmentController::class, 'index'])->name('commission-adjustments.index');
});
