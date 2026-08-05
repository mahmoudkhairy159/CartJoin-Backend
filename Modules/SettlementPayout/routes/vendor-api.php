<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Http\Controllers\Vendor\PayoutController as VendorPayoutController;
use Modules\SettlementPayout\App\Http\Controllers\Vendor\SettlementController as VendorSettlementController;

/*
|--------------------------------------------------------------------------
| Vendor API Routes — SettlementPayout Module (READ-ONLY)
|--------------------------------------------------------------------------
|
| Vendor admins read their own statements and payouts for the resolved
| tenant workspace (X-Tenant-ID, set by ResolveVendorTenantMiddleware).
| Every query is dual-scoped (vendor + tenant + approved link). There are
| NO write routes on this surface by construction.
|
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('settlements', [VendorSettlementController::class, 'index'])->name('settlements.index');
    Route::post('settlements/export', [VendorSettlementController::class, 'export'])->name('settlements.export');
    Route::get('settlements/{settlement}', [VendorSettlementController::class, 'show'])
        ->whereNumber('settlement')
        ->name('settlements.show');

    Route::get('payouts', [VendorPayoutController::class, 'index'])->name('payouts.index');
    Route::get('payouts/{payout}', [VendorPayoutController::class, 'show'])
        ->whereNumber('payout')
        ->name('payouts.show');
});
