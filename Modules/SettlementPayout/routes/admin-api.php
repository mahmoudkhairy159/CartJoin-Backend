<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Http\Controllers\Admin\PayoutController as AdminPayoutController;
use Modules\SettlementPayout\App\Http\Controllers\Admin\SettlementController as AdminSettlementController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — SettlementPayout Module
|--------------------------------------------------------------------------
|
| Platform admins: cross-tenant reconciliation reads and explicit, audited
| payout hold/release. Access is permission-gated; no settlement generation
| or approval is exposed on this surface.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    $statementGuard = 'admin-api';
    $statementPermission = 'permission';
    require __DIR__.'/statement-exports.php';

    Route::get('settlements/{settlement}', [AdminSettlementController::class, 'show'])
        ->whereNumber('settlement')->name('settlements.show');
    Route::get('settlements/{settlement}/lines', [AdminSettlementController::class, 'lines'])
        ->whereNumber('settlement')->name('settlements.lines.index');
    Route::get('settlements', [AdminSettlementController::class, 'index'])->name('settlements.index');

    Route::get('payouts', [AdminPayoutController::class, 'index'])->name('payouts.index');
    Route::get('payouts/{payout}/events', [AdminPayoutController::class, 'history'])->whereNumber('payout')->name('payouts.events');
    Route::post('payouts/{payout}/hold', [AdminPayoutController::class, 'hold'])
        ->whereNumber('payout')
        ->name('payouts.hold');
    Route::post('payouts/{payout}/release', [AdminPayoutController::class, 'release'])
        ->whereNumber('payout')
        ->name('payouts.release');
});
