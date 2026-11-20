<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Loyalty\App\Http\Controllers\Tenant\LoyaltyAccountController;
use Modules\Loyalty\App\Http\Controllers\Tenant\LoyaltyAdjustmentController;
use Modules\Loyalty\App\Http\Controllers\Tenant\LoyaltyProgramController;
use Modules\Loyalty\App\Http\Controllers\Tenant\LoyaltyTierController;
use Modules\Loyalty\App\Http\Controllers\Tenant\OrderRewardController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('loyalty/order-rewards', [OrderRewardController::class, 'index'])
        ->name('loyalty.order-rewards.index')->middleware('tenantPermission:loyalty.reconcile');
    Route::post('loyalty/order-rewards/{order}/retry', [OrderRewardController::class, 'retry'])
        ->whereNumber('order')->name('loyalty.order-rewards.retry')->middleware('tenantPermission:loyalty.reconcile');

    // Program lifecycle
    Route::prefix('loyalty/program')->name('loyalty.program.')->group(function (): void {
        Route::get('/', [LoyaltyProgramController::class, 'show'])->name('show')->middleware('tenantPermission:loyalty.program.show');
        Route::put('/', [LoyaltyProgramController::class, 'update'])->name('update')->middleware('tenantPermission:loyalty.program.manage');
        Route::get('versions', [LoyaltyProgramController::class, 'versions'])->name('versions.index')->middleware('tenantPermission:loyalty.program.show');
        Route::get('versions/{version}', [LoyaltyProgramController::class, 'showVersion'])->name('versions.show')->whereUuid('version')->middleware('tenantPermission:loyalty.program.show');
        Route::post('versions', [LoyaltyProgramController::class, 'storeVersion'])->name('versions.store')->middleware('tenantPermission:loyalty.program.manage');
        Route::post('versions/{version}/activate', [LoyaltyProgramController::class, 'activateVersion'])->name('versions.activate')->whereUuid('version')->middleware('tenantPermission:loyalty.program.activate');
        Route::post('pause', [LoyaltyProgramController::class, 'pause'])->name('pause')->middleware('tenantPermission:loyalty.program.activate');
        Route::post('resume', [LoyaltyProgramController::class, 'resume'])->name('resume')->middleware('tenantPermission:loyalty.program.activate');
        Route::post('wind-down', [LoyaltyProgramController::class, 'windDown'])->name('wind-down')->middleware('tenantPermission:loyalty.program.activate');
        Route::post('deactivate', [LoyaltyProgramController::class, 'deactivate'])->name('deactivate')->middleware('tenantPermission:loyalty.program.activate');
    });

    // Tiers
    Route::prefix('loyalty/tiers')->name('loyalty.tiers.')->group(function (): void {
        Route::get('/', [LoyaltyTierController::class, 'index'])->name('index')->middleware('tenantPermission:loyalty.tiers.show');
        Route::post('/', [LoyaltyTierController::class, 'store'])->name('store')->middleware('tenantPermission:loyalty.tiers.manage');
        Route::get('{tier}', [LoyaltyTierController::class, 'show'])->name('show')->whereUuid('tier')->middleware('tenantPermission:loyalty.tiers.show');
        Route::put('{tier}', [LoyaltyTierController::class, 'update'])->name('update')->whereUuid('tier')->middleware('tenantPermission:loyalty.tiers.manage');
        Route::post('{tier}/deactivate', [LoyaltyTierController::class, 'deactivate'])->name('deactivate')->whereUuid('tier')->middleware('tenantPermission:loyalty.tiers.manage');
    });

    // Accounts + adjustments
    Route::prefix('loyalty/accounts')->name('loyalty.accounts.')->group(function (): void {
        Route::get('/', [LoyaltyAccountController::class, 'index'])->name('index')->middleware('tenantPermission:loyalty.accounts.view');
        Route::get('{account}', [LoyaltyAccountController::class, 'show'])->name('show')->whereUuid('account')->middleware('tenantPermission:loyalty.accounts.view');
        Route::post('{account}/suspend', [LoyaltyAccountController::class, 'suspend'])->name('suspend')->whereUuid('account')->middleware('tenantPermission:loyalty.accounts.manage-status');
        Route::post('{account}/resume', [LoyaltyAccountController::class, 'resume'])->name('resume')->whereUuid('account')->middleware('tenantPermission:loyalty.accounts.manage-status');
        Route::post('{account}/adjustments', [LoyaltyAdjustmentController::class, 'store'])->name('adjustments.store')->whereUuid('account')->middleware('tenantPermission:loyalty.accounts.adjust');
    });

    Route::prefix('loyalty/adjustments')->name('loyalty.adjustments.')->group(function (): void {
        Route::get('/', [LoyaltyAdjustmentController::class, 'index'])->name('index')->middleware('tenantPermission:loyalty.accounts.adjust');
        Route::post('{adjustment}/approve', [LoyaltyAdjustmentController::class, 'approve'])->name('approve')->whereUuid('adjustment')->middleware('tenantPermission:loyalty.accounts.approve-large-adjustment');
        Route::post('{adjustment}/reject', [LoyaltyAdjustmentController::class, 'reject'])->name('reject')->whereUuid('adjustment')->middleware('tenantPermission:loyalty.accounts.approve-large-adjustment');
    });

    // Reports + exports
    Route::prefix('loyalty')->name('loyalty.reports.')->group(function (): void {
        Route::get('liability', [LoyaltyAccountController::class, 'liability'])->name('liability')->middleware('tenantPermission:loyalty.liability.view');
        Route::get('reports/aging', [LoyaltyAccountController::class, 'aging'])->name('aging')->middleware('tenantPermission:loyalty.liability.view');
        Route::get('reports/engagement', [LoyaltyAccountController::class, 'engagement'])->name('engagement')->middleware('tenantPermission:loyalty.reports.view');
        Route::post('reconciliation', [LoyaltyAccountController::class, 'queueReconciliation'])->name('reconciliation.queue')->middleware('tenantPermission:loyalty.reconcile');
        Route::get('reconciliation', [LoyaltyAccountController::class, 'reconciliation'])->name('reconciliation')->middleware('tenantPermission:loyalty.reconcile');
        Route::post('exports', [LoyaltyAccountController::class, 'storeExport'])->name('exports.store')->middleware('tenantPermission:loyalty.export');
        Route::get('exports/{export}', [LoyaltyAccountController::class, 'showExport'])->name('exports.show')->whereUuid('export')->middleware('tenantPermission:loyalty.export');
        Route::get('exports/{export}/download', [LoyaltyAccountController::class, 'downloadExport'])->name('exports.download')->whereUuid('export')->middleware('tenantPermission:loyalty.export');
    });
});
