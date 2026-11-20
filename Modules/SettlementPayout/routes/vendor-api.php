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
    $statementGuard = 'vendor-api';
    $statementPermission = 'vendorPermission';
    require __DIR__.'/statement-exports.php';

    Route::get('settlements', [VendorSettlementController::class, 'index'])->name('settlements.index');
    Route::get('settlements/{settlement}', [VendorSettlementController::class, 'show'])
        ->whereNumber('settlement')
        ->name('settlements.show');
    Route::get('settlements/{settlement}/lines', [VendorSettlementController::class, 'lines'])
        ->whereNumber('settlement')->name('settlements.lines.index');

    Route::get('payouts', [VendorPayoutController::class, 'index'])->name('payouts.index');
    Route::get('payout-balances/{currency}', [VendorPayoutController::class, 'balance'])
        ->whereNumber('currency')->name('payout-balances.show');
    Route::get('payouts/{payout}', [VendorPayoutController::class, 'show'])
        ->whereNumber('payout')
        ->name('payouts.show');
});
