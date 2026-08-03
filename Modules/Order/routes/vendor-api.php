<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\Vendor\OrderController;

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])
        ->name('orders.index')
        ->middleware('vendorPermission:orders.show');

    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->name('orders.show')
        ->middleware('vendorPermission:orders.show');

    Route::put('orders/{id}/status', [OrderController::class, 'updateStatus'])
        ->name('orders.update-status')
        ->middleware('vendorPermission:orders.update_status');
});
