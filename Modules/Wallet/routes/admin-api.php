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
        Route::get('reconciliation-cases', [WalletController::class, 'cases'])->name('cases.index')->middleware('permission:wallet.reconciliation.show');
        Route::get('reconciliation-cases/{case}', [WalletController::class, 'showCase'])->name('cases.show')->whereUuid('case')->middleware('permission:wallet.reconciliation.show');
        Route::post('accounts/{account}/freeze', [WalletController::class, 'freeze'])->name('accounts.freeze')->whereUuid('account')->middleware('permission:wallet.accounts.compliance-freeze');
        Route::post('accounts/{account}/unfreeze', [WalletController::class, 'unfreeze'])->name('accounts.unfreeze')->whereUuid('account')->middleware('permission:wallet.accounts.compliance-unfreeze');
    });
});
