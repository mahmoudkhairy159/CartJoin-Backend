<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\User\CheckoutController;
use Modules\Invoice\App\Http\Controllers\User\CheckoutSessionController;
use Modules\Invoice\App\Http\Controllers\User\CreditNoteController;
use Modules\Invoice\App\Http\Controllers\User\InvoiceController;
use Modules\Order\App\Http\Controllers\Api\BuyerOrderChangeRequestController;

/*
|--------------------------------------------------------------------------
| User API Routes — Invoice Module
|--------------------------------------------------------------------------
|
| Buyers check out, then list their own invoices and credit notes and
| download invoice PDFs. Ownership is scoped to auth()->id() === invoice.user_id.
|
| Checkout lives here (moved from Modules/Order) because one checkout is one
| umbrella invoice: it issues the invoice, creates that invoice's N
| vendor-split child orders, and initiates payment against the invoice.
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::post('checkout/start', [CheckoutSessionController::class, 'start'])->middleware('throttle:30,1,buyer-checkout.start')->name('checkout.start');
    Route::get('checkout/recover', [CheckoutSessionController::class, 'recover'])->name('checkout.recover');
    Route::get('checkout/{checkout}', [CheckoutSessionController::class, 'recover'])->whereUuid('checkout')->name('checkout.status');
    Route::post('checkout/{checkout}/buy-again', [CheckoutSessionController::class, 'start'])->whereUuid('checkout')->middleware('throttle:10,1,buyer-checkout.buy-again')->name('checkout.buy-again');
    Route::post('checkout', [CheckoutController::class, 'checkout'])->name('checkout');
    Route::prefix('order-drafts/{draft}')->group(function (): void {
        Route::get('/', [CheckoutController::class, 'showDraft'])->whereUuid('draft')->name('order-drafts.show');
        Route::post('/quote', [CheckoutController::class, 'quoteDraft'])->whereUuid('draft')->name('order-drafts.quote');
        Route::post('/confirm', [CheckoutController::class, 'confirmDraft'])->whereUuid('draft')->name('order-drafts.confirm');
    });

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
    // Cancels one owned child order as the existing whole-order operation.
    Route::post('invoices/{invoice}/orders/{order}/cancel', [InvoiceController::class, 'cancelOrder'])
        ->whereNumber('invoice')->whereNumber('order')->name('invoices.orders.cancel');

    Route::get('invoices/{invoice}/orders/{order}/change-requests', [BuyerOrderChangeRequestController::class, 'index'])
        ->whereNumber(['invoice', 'order'])->name('invoices.orders.change-requests.index');
    Route::post('invoices/{invoice}/orders/{order}/change-requests', [BuyerOrderChangeRequestController::class, 'store'])
        ->whereNumber(['invoice', 'order'])->name('invoices.orders.change-requests.store');
    Route::get('order-change-requests', [BuyerOrderChangeRequestController::class, 'history'])->name('order-change-requests.index');

    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->whereNumber('creditNote')->name('credit-notes.show');
});
