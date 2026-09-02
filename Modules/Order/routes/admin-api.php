<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Admin\OrderController;

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show');
});
