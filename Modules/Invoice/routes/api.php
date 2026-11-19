<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\User\CheckoutController;
use Modules\Invoice\App\Http\Controllers\User\CreditNoteController;
use Modules\Invoice\App\Http\Controllers\User\InvoiceController;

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
    Route::post('checkout', [CheckoutController::class, 'checkout'])->name('checkout');
    Route::prefix('order-drafts/{draft}')->group(function (): void {
        Route::get('/', [CheckoutController::class, 'showDraft'])->whereUuid('draft')->name('order-drafts.show');
        Route::post('/quote', [CheckoutController::class, 'quoteDraft'])->whereUuid('draft')->name('order-drafts.quote');
        Route::post('/confirm', [CheckoutController::class, 'confirmDraft'])->whereUuid('draft')->name('order-drafts.confirm');
    });

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
    // 079-multi-vendor-checkout: cancels one child order without affecting
    // siblings — the buyer's only order-level write, since there is no
    // direct Order endpoint on this guard (REQ-079-008).
    Route::post('invoices/{invoice}/orders/{order}/cancel', [InvoiceController::class, 'cancelOrder'])
        ->whereNumber('invoice')->whereNumber('order')->name('invoices.orders.cancel');

    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
});
