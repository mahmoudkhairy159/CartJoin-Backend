<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Http\Controllers\User\PaymentController;

/*
|--------------------------------------------------------------------------
| User API Routes — Payment Module
|--------------------------------------------------------------------------
|
| Customers may read their own payments, see which methods the storefront
| accepts, start payment for one of their own orders, and upload bank
| transfer proof.
|
| Routes are declared explicitly rather than with apiResource: a payment is
| a side effect of checkout, never something a customer creates, edits or
| deletes, and apiResource would publish store/update/destroy routes
| pointing at controller methods that do not exist.
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::get('payment/methods', [PaymentController::class, 'methods'])
        ->name('payment.methods');

    Route::post('orders/{order}/pay', [PaymentController::class, 'pay'])
        ->whereNumber('order')
        ->name('payment.pay');

    Route::get('invoices/{invoice}/payment-action', [PaymentController::class, 'paymentAction'])
        ->whereNumber('invoice')->name('payment.invoice-action');

    // BE-3: buyer polling payload for the payment-return page. Owner only;
    // the pending-payment inquiry inside is cache-locked to once per 30s.
    Route::get('invoices/{invoice}/payment-status', [PaymentController::class, 'paymentStatus'])
        ->whereNumber('invoice')->middleware('throttle:30,1')->name('payment.invoice-status');

    Route::post('invoices/{invoice}/resume-payment', [PaymentController::class, 'resumeInvoice'])
        ->whereNumber('invoice')->middleware('throttle:15,1')->name('payment.resume-invoice');

    Route::get('payments', [PaymentController::class, 'index'])
        ->name('payment.index');

    Route::get('payments/{payment}', [PaymentController::class, 'show'])
        ->whereNumber('payment')
        ->name('payment.show');

    Route::post('payments/{payment}/simulate', [PaymentController::class, 'simulate'])
        ->whereNumber('payment')->middleware('throttle:30,1')->name('payment.simulate');

    Route::post('payments/{payment}/refunds/{refund}/refund-simulate', [PaymentController::class, 'refundSimulate'])
        ->whereNumber(['payment', 'refund'])->middleware('throttle:30,1')->name('payment.refund-simulate');

    Route::post('payments/{payment}/proof', [PaymentController::class, 'proof'])
        ->whereNumber('payment')
        ->name('payment.proof');
});
