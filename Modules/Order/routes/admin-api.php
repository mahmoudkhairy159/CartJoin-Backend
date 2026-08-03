<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Admin\OrderController;

Route::prefix('v1')->name('admin-api.')->middleware(['auth:admin-api', 'permission:orders.show'])->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show');
});
