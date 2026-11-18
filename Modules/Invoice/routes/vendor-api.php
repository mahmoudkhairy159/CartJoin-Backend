<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoice\App\Http\Controllers\Vendor\InvoiceController;

/*
|--------------------------------------------------------------------------
| Vendor API Routes — Invoice Module
|--------------------------------------------------------------------------
|
| ResolveVendorTenantMiddleware is mounted one level up, on the `api/vendor`
| prefix group in RouteServiceProvider::mapVendorApiRoutes(). It validates
| the `X-Tenant-ID` workspace against an `approved` row in `tenant_vendors`
| (404, not 403) and merges the resolved `tenant_id` into the request, so
| the controller deliberately does not re-check the link. Vendor admins see
| only their own invoice lines, dual-scoped by vendor_id
| (via invoice_items.vendor_id) + resolved tenant_id, with buyer PII
| redacted.
|
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('invoices', [InvoiceController::class, 'index'])
        ->name('invoices.index')
        ->middleware('vendorPermission:invoices.show');

    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
        ->whereNumber('invoice')
        ->name('invoices.show')
        ->middleware('vendorPermission:invoices.show');
});
