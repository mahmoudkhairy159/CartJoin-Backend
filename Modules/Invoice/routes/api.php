<?php

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\User\CreditNoteController;
use Modules\Invoice\App\Http\Controllers\User\InvoiceController;

/*
|--------------------------------------------------------------------------
| User API Routes — Invoice Module
|--------------------------------------------------------------------------
|
| Buyers list their own invoices and credit notes and download invoice
| PDFs. Ownership is scoped to auth()->id() === invoice.user_id.
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');

    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
});
