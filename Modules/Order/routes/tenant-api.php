<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Tenant\OrderController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])
        ->name('orders.index')
        ->middleware('tenantPermission:orders.show');

    Route::get('orders/export', [OrderController::class, 'export'])
        ->name('orders.export')
        ->middleware('tenantPermission:orders.export');

    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->name('orders.show')
        ->middleware('tenantPermission:orders.show');

    Route::put('orders/{id}/status', [OrderController::class, 'updateStatus'])
        ->name('orders.update-status')
        ->middleware('tenantPermission:orders.update_status');

    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])
        ->name('orders.cancel')
        ->middleware('tenantPermission:orders.cancel');

    Route::post('orders/{id}/notes', [OrderController::class, 'addNote'])
        ->name('orders.add-note')
        ->middleware('tenantPermission:orders.add_note');
});
