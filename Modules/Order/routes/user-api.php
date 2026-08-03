<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\User\OrderController;

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::post('checkout', [OrderController::class, 'checkout'])->name('checkout');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
});
