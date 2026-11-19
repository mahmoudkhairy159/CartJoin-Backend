<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Admin\OrderController;
use Modules\Order\App\Http\Controllers\Admin\OrderItemController;
use Modules\Order\App\Http\Controllers\OrderConfirmationController;

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    // Before the {id} wildcard — which is numeric-constrained as well, so the
    // literal segment can never be swallowed by it.
    Route::get('orders/list-dropdown', [OrderController::class, 'listDropdown'])->name('orders.listDropdown');
    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->whereNumber('id')
        ->name('orders.show');

    Route::get('orders/{id}/confirmation', [OrderConfirmationController::class, 'admin'])
        ->whereNumber('id')->name('orders.confirmation')->middleware(['auth:admin-api', 'permission:orders.show']);

    // Order lines as a pickable resource. Dropdown only, and always scoped to
    // one order (`orderId` is required) — there is no cross-order line list.
    Route::get('order-items/list-dropdown', [OrderItemController::class, 'listDropdown'])->name('order-items.listDropdown');
});
