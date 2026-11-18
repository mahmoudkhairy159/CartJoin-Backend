<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\Admin\InvoiceController;
use Modules\Invoice\App\Http\Controllers\Admin\InvoiceSequenceController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — Invoice Module
|--------------------------------------------------------------------------
|
| Platform admin read-only cross-tenant access to invoices and the sequence
| integrity report.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');

    Route::get('invoice-sequences/integrity', [InvoiceSequenceController::class, 'integrity'])->name('invoice-sequences.integrity');
});
