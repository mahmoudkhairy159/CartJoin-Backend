<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Wallet\App\Http\Controllers\Tenant\WalletAccountController;
use Modules\Wallet\App\Http\Controllers\Tenant\WalletAdjustmentController;
use Modules\Wallet\App\Http\Controllers\Tenant\WalletReportingController;

/**
 * Tenant-admin Wallet routes (T057).
 * Every route uses auth:tenant-api + one exact tenantPermission:* key.
 */
Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('wallet/cashback-policy', [\Modules\Wallet\App\Http\Controllers\CashbackController::class, 'policy'])->name('wallet.cashback.policy')->middleware('tenantPermission:wallet.cashback.manage');
    Route::put('wallet/cashback-policy', [\Modules\Wallet\App\Http\Controllers\CashbackController::class, 'configure'])->name('wallet.cashback.update')->middleware('tenantPermission:wallet.cashback.manage');

    Route::prefix('wallet/accounts')->name('wallet.accounts.')->group(function (): void {
        Route::get('/', [WalletAccountController::class, 'index'])->name('index')->middleware('tenantPermission:wallet.accounts.show');
        Route::get('{account}', [WalletAccountController::class, 'show'])->name('show')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.show');
        Route::get('{account}/ledger', [WalletAccountController::class, 'ledger'])->name('ledger')->whereUuid('account')->middleware('tenantPermission:wallet.ledger.show');
        Route::post('{account}/adjustments', [WalletAdjustmentController::class, 'store'])->name('adjustments.store')->whereUuid('account')->middleware('tenantPermission:wallet.adjustments.request');
        Route::post('{account}/freeze', [WalletAccountController::class, 'freeze'])->name('freeze')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.freeze');
        Route::post('{account}/unfreeze', [WalletAccountController::class, 'unfreeze'])->name('unfreeze')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.unfreeze');
        Route::post('{account}/begin-closing', [WalletAccountController::class, 'beginClosing'])->name('begin-closing')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.close');
        Route::post('{account}/abort-closing', [WalletAccountController::class, 'abortClosing'])->name('abort-closing')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.close');
        Route::post('{account}/close', [WalletAccountController::class, 'close'])->name('close')->whereUuid('account')->middleware('tenantPermission:wallet.accounts.close');
    });

    Route::prefix('wallet/adjustments')->name('wallet.adjustments.')->group(function (): void {
        Route::get('/', [WalletAdjustmentController::class, 'index'])->name('index')->middleware('tenantPermission:wallet.adjustments.approve');
        Route::post('{adjustment}/approve', [WalletAdjustmentController::class, 'approve'])->name('approve')->whereUuid('adjustment')->middleware('tenantPermission:wallet.adjustments.approve');
        Route::post('{adjustment}/reject', [WalletAdjustmentController::class, 'reject'])->name('reject')->whereUuid('adjustment')->middleware('tenantPermission:wallet.adjustments.reject');
    });

    Route::prefix('wallet')->name('wallet.reports.')->group(function (): void {
        Route::get('liability', [WalletReportingController::class, 'liability'])->name('liability')->middleware('tenantPermission:wallet.liability.show');
        Route::get('reconciliation-cases', [WalletReportingController::class, 'cases'])->name('cases.index')->middleware('tenantPermission:wallet.reconciliation.show');
        Route::get('reconciliation-cases/{case}', [WalletReportingController::class, 'showCase'])->name('cases.show')->whereUuid('case')->middleware('tenantPermission:wallet.reconciliation.show');
        Route::post('reconciliation-cases/{case}/resolve', [WalletReportingController::class, 'resolveCase'])->name('cases.resolve')->whereUuid('case')->middleware('tenantPermission:wallet.reconciliation.resolve');
        Route::get('reconciliation-runs', [WalletReportingController::class, 'listRuns'])->name('runs.index')->middleware('tenantPermission:wallet.reconciliation.show');
        Route::get('reconciliation-runs/{run}', [WalletReportingController::class, 'showRun'])->whereUuid('run')->name('runs.show')->middleware('tenantPermission:wallet.reconciliation.show');
        Route::post('reconciliation-runs', [WalletReportingController::class, 'startRun'])->name('runs.start')->middleware('tenantPermission:wallet.reconciliation.resolve');
        Route::post('reconciliation-cases/{case}/compensation-request', [WalletReportingController::class, 'caseCommand'])
            ->defaults('action', 'compensation-request')->whereUuid('case')->name('cases.compensate')
            ->middleware(['tenantPermission:wallet.reconciliation.resolve', 'tenantPermission:wallet.adjustments.request']);
        Route::post('reconciliation-cases/{case}/{action}', [WalletReportingController::class, 'caseCommand'])
            ->whereUuid('case')->whereIn('action', ['assign', 'recheck', 'verify', 'dismiss'])->name('cases.command')->middleware('tenantPermission:wallet.reconciliation.resolve');
        Route::post('exports', [WalletReportingController::class, 'storeExport'])->name('exports.store')->middleware('tenantPermission:wallet.exports.create');
        Route::get('exports/{export}', [WalletReportingController::class, 'showExport'])->name('exports.show')->whereUuid('export')->middleware('tenantPermission:wallet.exports.create');
        Route::get('exports/{export}/download', [WalletReportingController::class, 'downloadExport'])->name('exports.download')->whereUuid('export')->middleware('tenantPermission:wallet.exports.create');
    });
});
