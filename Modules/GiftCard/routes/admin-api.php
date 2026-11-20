<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\Admin\GiftCardController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    $giftCardSurface = 'admin-api';

    require __DIR__.'/gift-card-operations.php';

    Route::get('gift-card-overview', [GiftCardController::class, 'overview'])->name('gift-cards.overview')->middleware('permission:gift-cards.show');
    Route::get('gift-card-reconciliation', [GiftCardController::class, 'reconciliation'])->name('gift-cards.reconciliation')->middleware('permission:gift-cards.reconcile');
    Route::get('gift-card-security-alerts', [GiftCardController::class, 'securityAlerts'])->name('gift-cards.security-alerts')->middleware('permission:gift-cards.security-monitor');
});
