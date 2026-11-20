<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\Tenant\GiftCardController;
use Modules\GiftCard\App\Http\Controllers\Tenant\GiftCardPolicyController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('gift-cards', [GiftCardController::class, 'index'])->name('gift-cards.index')->middleware('tenantPermission:gift-cards.show');
    Route::post('gift-cards', [GiftCardController::class, 'store'])->name('gift-cards.store')->middleware('tenantPermission:gift-cards.create');
    Route::get('gift-cards/{publicId}', [GiftCardController::class, 'show'])->name('gift-cards.show')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.show');
    Route::post('gift-cards/{publicId}/suspend', [GiftCardController::class, 'suspend'])->name('gift-cards.suspend')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.suspend');
    Route::post('gift-cards/{publicId}/resume', [GiftCardController::class, 'resume'])->name('gift-cards.resume')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.resume');
    Route::get('gift-card-approvals', [GiftCardController::class, 'approvals'])->name('gift-cards.approvals.index')->middleware('tenantPermission:gift-cards.show');
    Route::post('gift-card-approvals/{publicId}/approve', [GiftCardController::class, 'approve'])->name('gift-cards.approvals.approve')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.approve');
    Route::post('gift-card-approvals/{publicId}/reject', [GiftCardController::class, 'reject'])->name('gift-cards.approvals.reject')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.approve');
    Route::post('gift-cards/{publicId}/cancel', [GiftCardController::class, 'cancel'])->name('gift-cards.cancel')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.cancel');
    Route::post('gift-cards/{publicId}/adjustments', [GiftCardController::class, 'adjust'])->name('gift-cards.adjust')->whereUuid('publicId')->middleware('tenantPermission:gift-cards.adjust');
    Route::get('gift-card-policies/{type}', [GiftCardPolicyController::class, 'show'])->name('gift-card-policies.show')->whereIn('type', ['purchased', 'compensatory'])->middleware('tenantPermission:gift-card-policies.show');
    Route::put('gift-card-policies/{type}', [GiftCardPolicyController::class, 'update'])->name('gift-card-policies.update')->whereIn('type', ['purchased', 'compensatory'])->middleware('tenantPermission:gift-card-policies.update');
    Route::get('gift-card-liability', [GiftCardController::class, 'liability'])->name('gift-cards.liability')->middleware('tenantPermission:gift-cards.liability-report');
    Route::post('gift-card-exports', [GiftCardController::class, 'export'])->name('gift-cards.exports.store')->middleware('tenantPermission:gift-cards.export');
});
