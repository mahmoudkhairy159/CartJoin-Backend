<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\OrderConfirmationController;
use Modules\Order\App\Http\Controllers\Tenant\BuyerOrderChangeRequestController;
use Modules\Order\App\Http\Controllers\Tenant\OrderAddressCorrectionController;
use Modules\Order\App\Http\Controllers\Tenant\OrderController;
use Modules\Order\App\Http\Controllers\Tenant\OrderExportController;
use Modules\Order\App\Http\Controllers\Tenant\OrderQuantityReductionController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])
        ->name('orders.index')
        ->middleware('tenantPermission:orders.show');

    Route::get('orders/export', [OrderExportController::class, 'store'])
        ->name('orders.export')
        ->middleware('tenantPermission:orders.export');

    Route::prefix('orders/exports')->middleware('tenantPermission:orders.export')->group(function (): void {
        Route::post('/', [OrderExportController::class, 'store'])->name('orders.exports.store');
        Route::get('/{export}', [OrderExportController::class, 'show'])->whereUuid('export')->name('orders.exports.show');
        Route::get('/{export}/download', [OrderExportController::class, 'download'])->whereUuid('export')->name('orders.exports.download');
    });

    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->whereNumber('id')
        ->name('orders.show')
        ->middleware('tenantPermission:orders.show');

    Route::get('orders/{id}/confirmation', [OrderConfirmationController::class, 'tenant'])
        ->whereNumber('id')->name('orders.confirmation')->middleware('tenantPermission:orders.show');

    Route::put('orders/{id}/status', [OrderController::class, 'updateStatus'])
        ->whereNumber('id')
        ->name('orders.update-status')
        ->middleware('tenantPermission:orders.update_status');

    Route::post('orders/{id}/gift-card-settlement/retry', [OrderController::class, 'retryGiftCardSettlement'])
        ->whereNumber('id')->name('orders.gift-card-settlement.retry')->middleware('tenantPermission:orders.update_status');
    Route::post('orders/{id}/wallet-settlement/retry', [OrderController::class, 'retryWalletSettlement'])
        ->whereNumber('id')->name('orders.wallet-settlement.retry')->middleware('tenantPermission:orders.update_status');

    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])
        ->name('orders.cancel')
        ->middleware('tenantPermission:orders.cancel');

    Route::get('orders/{order}/quantity-reductions', [OrderQuantityReductionController::class, 'index'])
        ->whereNumber('order')->name('orders.quantity-reductions.index')->middleware('tenantPermission:orders.amend');

    Route::post('orders/{order}/quantity-reductions', [OrderQuantityReductionController::class, 'store'])
        ->whereNumber('order')->name('orders.quantity-reductions.store')->middleware('tenantPermission:orders.amend');

    Route::post('orders/{order}/quantity-reductions/{reduction}/abandon', [OrderQuantityReductionController::class, 'abandon'])
        ->whereNumber(['order', 'reduction'])->name('orders.quantity-reductions.abandon')->middleware('tenantPermission:orders.amend');

    Route::get('orders/{order}/buyer-change-requests', [BuyerOrderChangeRequestController::class, 'index'])
        ->whereNumber('order')->name('orders.buyer-change-requests.index')->middleware('tenantPermission:orders.amend');

    Route::post('orders/{order}/buyer-change-requests/{changeRequest}/review', [BuyerOrderChangeRequestController::class, 'review'])
        ->whereNumber(['order', 'changeRequest'])->name('orders.buyer-change-requests.review')->middleware('tenantPermission:orders.amend');

    Route::get('orders/{order}/address-corrections', [OrderAddressCorrectionController::class, 'index'])
        ->whereNumber('order')->name('orders.address-corrections.index')->middleware('tenantPermission:orders.amend');

    Route::post('orders/{order}/address-corrections', [OrderAddressCorrectionController::class, 'store'])
        ->whereNumber('order')->name('orders.address-corrections.store')->middleware('tenantPermission:orders.amend');

    Route::post('orders/{id}/notes', [OrderController::class, 'addNote'])
        ->whereNumber('id')
        ->name('orders.add-note')
        ->middleware('tenantPermission:orders.add_note');
});
