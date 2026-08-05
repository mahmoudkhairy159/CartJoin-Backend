<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Loyalty\App\Http\Controllers\Admin\LoyaltyController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    Route::prefix('loyalty')->name('loyalty.')->group(function (): void {
        Route::get('overview', [LoyaltyController::class, 'overview'])->name('overview')->middleware('permission:loyalty.programs.show-all');
        Route::get('reconciliation', [LoyaltyController::class, 'reconciliation'])->name('reconciliation')->middleware('permission:loyalty.reconcile');
        Route::get('risk-alerts', [LoyaltyController::class, 'riskAlerts'])->name('risk-alerts.index')->middleware('permission:loyalty.risk-monitor');
    });
});
