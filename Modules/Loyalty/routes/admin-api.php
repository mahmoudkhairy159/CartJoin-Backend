<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Loyalty\App\Http\Controllers\Admin\LoyaltyController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    Route::prefix('loyalty')->name('loyalty.')->group(function (): void {
        Route::get('overview', [LoyaltyController::class, 'overview'])->name('overview')->middleware('permission:loyalty.programs.show-all');
        // Queues one ReconcileLoyaltyBalancesJob per tenant and answers 202.
        Route::post('reconciliation', [LoyaltyController::class, 'queueReconciliation'])->name('reconciliation.queue')->middleware('permission:loyalty.reconcile');
        // Read-only preview of the scope a run would cover. It must never
        // regain its former write behaviour: a GET that mutates is replayable
        // by any intermediary (LOYALTY-OPEN-1).
        Route::get('reconciliation', [LoyaltyController::class, 'reconciliationPreview'])->name('reconciliation.preview')->middleware('permission:loyalty.reconcile');
        Route::get('reconciliation/{run}', [LoyaltyController::class, 'reconciliationRun'])->whereUuid('run')->name('reconciliation.show')->middleware('permission:loyalty.reconcile');
        Route::patch('risk-alerts/{alert}', [LoyaltyController::class, 'updateRiskAlert'])->whereUuid('alert')->name('risk-alerts.update')
            ->middleware(['permission:loyalty.risk-monitor', 'permission:loyalty.reconcile']);
        Route::get('risk-alerts', [LoyaltyController::class, 'riskAlerts'])->name('risk-alerts.index')->middleware('permission:loyalty.risk-monitor');
    });
});
