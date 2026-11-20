<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\PayoutController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\PayoutReconciliationController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementFinanceExceptionController;
use Modules\SettlementPayout\App\Http\Controllers\Tenant\SettlementPaymentEvidenceController;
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

    Route::prefix('settlement-payment-evidence')->name('settlement-payment-evidence.')
        ->middleware('tenantPermission:settlement-payment-evidence.show')->controller(SettlementPaymentEvidenceController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('tenantPermission:settlement-payment-evidence.submit')->name('store');
            Route::post('{entry}/review', 'review')->whereNumber('entry')
                ->middleware('tenantPermission:settlement-payment-evidence.review')->name('review');
        });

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
    Route::get('settlement-balances/{vendor}/{currency}', [SettlementController::class, 'balance'])
        ->whereNumber(['vendor', 'currency'])
        ->name('settlement-balances.show');
    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');
    Route::post('settlement-generation-runs', [SettlementController::class, 'queueGeneration'])->name('settlement-generation-runs.store');
    Route::get('settlement-generation-runs/{run}', [SettlementController::class, 'showGenerationRun'])
        ->whereNumber('run')->name('settlement-generation-runs.show');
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
    Route::post('settlements/{settlement}/roll-forward', [SettlementController::class, 'rollForward'])
        ->whereNumber('settlement')
        ->name('settlements.roll-forward');
    Route::post('settlements/{settlement}/adjust', [SettlementController::class, 'adjust'])
        ->whereNumber('settlement')
        ->name('settlements.adjust');

    Route::prefix('payout-reconciliation')->name('payout-reconciliation.')->controller(PayoutReconciliationController::class)->group(function () {
        Route::middleware('tenantPermission:payout-reconciliation.show')->group(function () {
            Route::get('imports', 'listImports')->name('imports.index');
            Route::get('imports/{import}', 'showImport')->whereNumber('import')->name('imports.show');
            Route::get('imports/{import}/entries', 'importEntries')->whereNumber('import')->name('imports.entries');
            Route::get('exceptions', 'exceptions')->name('exceptions');
            Route::get('unreconciled-payouts', 'unreconciledPayouts')->name('unreconciled-payouts');
            Route::get('entries/{entry}', 'showEntry')->whereNumber('entry')->name('entries.show');
        });
        Route::middleware('tenantPermission:payout-reconciliation.import')->group(function () {
            Route::post('imports', 'import')->name('imports.store');
            Route::post('imports/{import}/retry', 'retryImport')->whereNumber('import')->name('imports.retry');
        });
        Route::middleware(['tenantPermission:payout-reconciliation.show', 'tenantPermission:payout-reconciliation.review'])->group(function () {
            Route::post('entries/{entry}/recheck', 'recheck')->whereNumber('entry')->name('entries.recheck');
            Route::post('entries/{entry}/acknowledge', 'acknowledge')->whereNumber('entry')->name('entries.acknowledge');
        });
        Route::post('entries/{entry}/post-return', 'postReturn')->whereNumber('entry')
            ->middleware(['tenantPermission:payout-reconciliation.show', 'tenantPermission:payout-reconciliation.post-return'])
            ->name('entries.post-return');
    });

    // Payouts — list, show, lifecycle transitions.
    Route::get('payouts', [PayoutController::class, 'index'])->name('payouts.index');
    Route::get('payouts/{payout}/events', [PayoutController::class, 'history'])->whereNumber('payout')->name('payouts.events');
    Route::get('payouts/{payout}', [PayoutController::class, 'show'])
        ->whereNumber('payout')
        ->name('payouts.show');
    Route::post('payouts/{payout}/process', [PayoutController::class, 'markProcessing'])
        ->whereNumber('payout')
        ->name('payouts.process');
    Route::post('payouts/{payout}/paid', [PayoutController::class, 'recordPaid'])
        ->whereNumber('payout')
        ->name('payouts.paid');
    Route::post('payouts/{payout}/outcome-unknown', [PayoutController::class, 'markOutcomeUnknown'])
        ->whereNumber('payout')
        ->name('payouts.outcome-unknown');
    Route::post('payouts/{payout}/verify-evidence', [PayoutController::class, 'verifyEvidence'])
        ->whereNumber('payout')
        ->name('payouts.verify-evidence');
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
