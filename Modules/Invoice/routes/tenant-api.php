<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\InvoiceSequenceController;
use Modules\Invoice\App\Http\Controllers\Tenant\CreditNoteController;
use Modules\Invoice\App\Http\Controllers\Tenant\InvoiceController;
use Modules\Invoice\App\Http\Controllers\Tenant\InvoiceSettingsController;
use Modules\Invoice\App\Http\Controllers\Tenant\OrderDraftController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — Invoice Module
|--------------------------------------------------------------------------
|
| Tenant admins list/view/cancel invoices, manage invoice settings, view
| credit notes, and export invoices within their own tenant. Tenant
| identity is resolved from the authenticated tenant-api guard header
| (X-Tenant-ID), never the body.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::prefix('order-drafts')->middleware('tenantPermission:order-drafts.manage')->group(function (): void {
        Route::get('/', [OrderDraftController::class, 'index'])->name('order-drafts.index');
        Route::post('/', [OrderDraftController::class, 'store'])->name('order-drafts.store');
        Route::post('/{draft}/revoke', [OrderDraftController::class, 'revoke'])->whereUuid('draft')->name('order-drafts.revoke');
    });
    // Per-action tenantPermission is also registered in each controller's
    // constructor so checks hold no matter how the route is reached.
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');

    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->whereNumber('creditNote')->name('credit-notes.show');
    Route::get('credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf'])->whereNumber('creditNote')->name('credit-notes.pdf');

    Route::get('invoice-settings', [InvoiceSettingsController::class, 'show'])->name('invoice-settings.show');
    Route::put('invoice-settings', [InvoiceSettingsController::class, 'update'])->name('invoice-settings.update');

    Route::prefix('invoice-sequences')->name('invoice-sequences.')->middleware('tenantPermission:invoice-sequences.show')->group(function (): void {
        Route::get('integrity', [InvoiceSequenceController::class, 'integrity'])->name('integrity');
        Route::get('exceptions', [InvoiceSequenceController::class, 'exceptions'])->name('exceptions');
        Route::get('documents/{documentType}/{document}', [InvoiceSequenceController::class, 'document'])
            ->whereIn('documentType', ['invoice', 'credit_note'])->whereNumber('document')->name('documents.show');
    });
});
