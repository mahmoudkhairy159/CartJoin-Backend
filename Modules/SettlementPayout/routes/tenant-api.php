<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\PayoutController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementFinanceExceptionController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementSettingController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — SettlementPayout Module
|--------------------------------------------------------------------------
|
| Tenant finance admins: configure schedules, generate/approve statements,
| dispute/resolve/adjust, and drive the manual payout lifecycle within their
| own tenant. Tenant identity is resolved from the tenant-api guard.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    $statementGuard = 'tenant-api';
    $statementPermission = 'tenantPermission';
    require __DIR__.'/statement-exports.php';

    Route::get('settlement-exceptions', [SettlementFinanceExceptionController::class, 'index'])
        ->middleware('tenantPermission:settlement-exceptions.show')
        ->name('settlement-exceptions.index');
    Route::get('settlement-exceptions/{exception}', [SettlementFinanceExceptionController::class, 'show'])
        ->middleware('tenantPermission:settlement-exceptions.show')
        ->whereNumber('exception')
        ->name('settlement-exceptions.show');
    Route::post('settlement-exceptions/{exception}/review', [SettlementFinanceExceptionController::class, 'review'])
        ->middleware('tenantPermission:settlement-exceptions.review')
        ->whereNumber('exception')
        ->name('settlement-exceptions.review');

    // Settlement settings (per tenant/vendor relationship).
    Route::get('settlement-settings', [SettlementSettingController::class, 'index'])->name('settlement-settings.index');
    Route::get('settlement-settings/{vendorId}', [SettlementSettingController::class, 'show'])
        ->whereNumber('vendorId')
        ->name('settlement-settings.show');
    Route::put('settlement-settings', [SettlementSettingController::class, 'upsert'])->name('settlement-settings.upsert');

    // Settlements — list, show, generate, approve, dispute, resolve, adjust, export.
    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');
    Route::get('settlements/{settlement}', [SettlementController::class, 'show'])
        ->whereNumber('settlement')
        ->name('settlements.show');
    Route::get('settlements/{settlement}/lines', [SettlementController::class, 'lines'])
        ->whereNumber('settlement')->name('settlements.lines.index');
    Route::post('settlements/{settlement}/approve', [SettlementController::class, 'approve'])
        ->whereNumber('settlement')
        ->name('settlements.approve');
    Route::post('settlements/{settlement}/dispute', [SettlementController::class, 'dispute'])
        ->whereNumber('settlement')
        ->name('settlements.dispute');
    Route::post('settlements/{settlement}/resolve-dispute', [SettlementController::class, 'resolveDispute'])
        ->whereNumber('settlement')
        ->name('settlements.resolve-dispute');
    Route::post('settlements/{settlement}/adjust', [SettlementController::class, 'adjust'])
        ->whereNumber('settlement')
        ->name('settlements.adjust');

    // Payouts — list, show, lifecycle transitions.
    Route::get('payouts', [PayoutController::class, 'index'])->name('payouts.index');
    Route::get('payouts/{payout}', [PayoutController::class, 'show'])
        ->whereNumber('payout')
        ->name('payouts.show');
    Route::post('payouts/{payout}/process', [PayoutController::class, 'markProcessing'])
        ->whereNumber('payout')
        ->name('payouts.process');
    Route::post('payouts/{payout}/paid', [PayoutController::class, 'recordPaid'])
        ->whereNumber('payout')
        ->name('payouts.paid');
    Route::post('payouts/{payout}/fail', [PayoutController::class, 'fail'])
        ->whereNumber('payout')
        ->name('payouts.fail');
    Route::post('payouts/{payout}/retry', [PayoutController::class, 'retry'])
        ->whereNumber('payout')
        ->name('payouts.retry');
    Route::post('payouts/{payout}/hold', [PayoutController::class, 'hold'])
        ->whereNumber('payout')
        ->name('payouts.hold');
    Route::post('payouts/{payout}/release', [PayoutController::class, 'release'])
        ->whereNumber('payout')
        ->name('payouts.release');
    Route::post('payouts/{payout}/cancel', [PayoutController::class, 'cancel'])
        ->whereNumber('payout')
        ->name('payouts.cancel');
    Route::post('payouts/{payout}/recover', [PayoutController::class, 'recover'])
        ->whereNumber('payout')
        ->name('payouts.recover');
});
