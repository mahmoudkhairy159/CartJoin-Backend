# Quickstart: Invoice Module

## Prerequisites

```bash
composer require barryvdh/laravel-dompdf
php artisan module:migrate-fresh-ordered
php artisan migrate --seed
```

Register `Modules/Invoice/tests` in `phpunit.xml` per this repo's convention
(new module test directories are not auto-discovered).

## Manual verification flow

1. As a **tenant admin**, `PUT /api/tenant/v1/invoice-settings` with
   `is_enabled: true` and a `legal_name` — confirms settings are readable
   before any invoice exists.
2. As a **user**, place and pay for an order (existing Order/Payment flow).
   Confirm an `Invoice` row is created with `status = paid` and
   `invoice_number` following `INV-<tenant>-<period>-<seq>` (or whatever
   format `InvoiceNumberGenerator` produces) with no gap versus the prior
   invoice for the same tenant.
3. As the **user**, `GET /api/user/v1/invoices/{id}/pdf` immediately after —
   expect a "not ready" response; retry after the queue worker processes
   `RenderInvoicePdfJob` — expect the file.
4. As a **tenant admin**, trigger a partial refund on that order (existing
   Refund flow). Confirm exactly one `CreditNote` is created, its
   `SUM(amount + tax_amount)` equals the refund total, and the parent
   `Invoice.status` becomes `partially_credited`.
5. As the **tenant admin of a different tenant**, `GET
   /api/tenant/v1/invoices/{id}` using the first tenant's invoice id —
   expect 404.
6. As a **vendor admin**, `GET /api/vendor/v1/invoices` — confirm the
   response contains only that vendor's product lines and no `email`/`phone`
   field anywhere in the payload.
7. As a **platform admin**, `GET /api/admin/v1/invoice-sequences/integrity` —
   confirm it reports zero gaps under normal operation.
8. Concurrency check (automated test, not manual): dispatch two simultaneous
   `IssueInvoiceOnOrderPaid` events for the same tenant and assert the two
   resulting `invoice_number` values are consecutive with no duplicate; a
   third simultaneous event for a *different* tenant must not be delayed by
   the first tenant's lock.
