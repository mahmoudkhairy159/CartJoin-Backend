<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Commission\App\Http\Controllers\Tenant\CommissionAdjustmentController;
use Modules\Commission\App\Http\Controllers\Tenant\CommissionController;
use Modules\Commission\App\Http\Controllers\Tenant\CommissionRuleController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — Commission Module
|--------------------------------------------------------------------------
|
| Tenant admins manage commission rules, preview commissions, and record
| manual adjustments within their own tenant. Tenant identity is resolved
| from the authenticated tenant-api guard, never the body.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    // Commission rules — CRUD, atomic bulk creation and activation.
    Route::post('commission-rules/bulk', [CommissionRuleController::class, 'storeBulk'])
        ->name('commission-rules.bulk');
    Route::apiResource('commission-rules', CommissionRuleController::class)
        ->names('commission-rules');
    Route::post('commission-rules/{rule}/activate', [CommissionRuleController::class, 'activate'])
        ->whereNumber('rule')
        ->name('commission-rules.activate');
    Route::post('commission-rules/{rule}/deactivate', [CommissionRuleController::class, 'deactivate'])
        ->whereNumber('rule')
        ->name('commission-rules.deactivate');

    // Commissions — list, show, preview, and capture. Statement exports live in SettlementPayout.
    Route::get('commissions', [CommissionController::class, 'index'])->name('commissions.index');
    Route::get('commissions/preview', [CommissionController::class, 'preview'])->name('commissions.preview');
    Route::post('commissions/capture', [CommissionController::class, 'capture'])->name('commissions.capture');
    Route::get('commissions/{commission}', [CommissionController::class, 'show'])
        ->whereNumber('commission')
        ->name('commissions.show');

    // Manual adjustments.
    Route::get('commission-adjustments', [CommissionAdjustmentController::class, 'index'])->name('commission-adjustments.index');
    Route::post('commission-adjustments', [CommissionAdjustmentController::class, 'store'])->name('commission-adjustments.store');
});
