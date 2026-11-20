<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Wallet\App\Http\Controllers\Admin\WalletController;

/**
 * Platform-admin Wallet routes (T057).
 * Aggregate oversight + compliance freeze/unfreeze only.
 */
Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    Route::prefix('wallet')->name('wallet.')->group(function (): void {
        Route::get('overview', [WalletController::class, 'overview'])->name('overview')->middleware('permission:wallet.overview.show');
        // Additive companion to `overview`, on the *same* permission: no new ACL
        // key, and `overview` itself is untouched so a deploy skew costs one tile.
        Route::get('overview/insights', [WalletController::class, 'insights'])->name('overview.insights')->middleware('permission:wallet.overview.show');
        Route::get('reconciliation-runs', [WalletController::class, 'listRuns'])->name('runs.index')->middleware('permission:wallet.reconciliation.show');
        Route::get('reconciliation-runs/{run}', [WalletController::class, 'showRun'])->whereUuid('run')->name('runs.show')->middleware('permission:wallet.reconciliation.show');
        Route::get('reconciliation-cases', [WalletController::class, 'cases'])->name('cases.index')->middleware('permission:wallet.reconciliation.show');
        Route::get('reconciliation-cases/{case}', [WalletController::class, 'showCase'])->name('cases.show')->whereUuid('case')->middleware('permission:wallet.reconciliation.show');
        Route::post('accounts/{account}/freeze', [WalletController::class, 'freeze'])->name('accounts.freeze')->whereUuid('account')->middleware('permission:wallet.accounts.compliance-freeze');
        Route::post('accounts/{account}/unfreeze', [WalletController::class, 'unfreeze'])->name('accounts.unfreeze')->whereUuid('account')->middleware('permission:wallet.accounts.compliance-unfreeze');
    });
});
