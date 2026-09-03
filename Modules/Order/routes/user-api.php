<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\User\OrderController;

// 079-multi-vendor-checkout: GET /orders, GET /orders/{id}, and
// POST /orders/{id}/cancel are removed (REQ-079-008) — the buyer has no
// direct Order surface. Purchase history lives entirely on
// Modules/Invoice's user routes; cancellation moved to
// POST /invoices/{invoice}/orders/{order}/cancel.
Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::post('checkout', [OrderController::class, 'checkout'])->name('checkout');
});
