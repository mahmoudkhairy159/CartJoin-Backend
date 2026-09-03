# Phase 0 Research: Invoice Module

## Gapless sequential numbering under concurrency

**Decision**: Dedicated `invoice_number_sequences` table keyed
`(tenant_id, series, period)`, allocated via `SELECT ... FOR UPDATE` inside a
short, dedicated DB transaction:

```php
DB::transaction(function () use ($tenantId, $series, $period) {
    $seq = InvoiceNumberSequence::query()
        ->where(compact('tenantId', 'series', 'period'))
        ->lockForUpdate()
        ->first();
    $seq ??= InvoiceNumberSequence::create([...'last_number' => 0]);
    $seq->increment('last_number');
    return $seq->last_number;
});
```

**Rationale**: `COUNT(*) + 1` and `MAX(number) + 1` both race under
concurrent writers; auto-increment IDs produce gaps on rollback. A
row-locked counter table, scoped per tenant (not a single global sentinel
row), guarantees gapless allocation for one tenant without serializing
issuance across the whole platform. Prior art: Edge platform's
`InvoiceNumberGenerator`, adapted to be tenant-scoped instead of global.

**Alternatives considered**:
- Database sequence objects (`CREATE SEQUENCE`) — MySQL/MariaDB (this
  project's DB) has no native sequence object; would require a vendor-specific
  workaround, rejected for portability.
- Optimistic locking with retry loop — adds unbounded retry latency under
  contention and is harder to reason about than a short pessimistic lock that
  is held only for the duration of one row update.
- UUID-based external identifiers — do not satisfy the legal requirement for
  human-readable, sequential invoice numbers.

**Placement**: Issuance runs in its own transaction, triggered by a queued
listener reacting to the `OrderPaid` (or equivalent Payment-capture) event —
never inside the checkout or payment-capture transaction itself, so a
sequence lock is never on the critical path of card authorization or
inventory reservation. This mirrors the spec's REQ-078-002 and the design
doc's explicit warning against holding the lock for checkout's duration.

## PDF rendering library

**Decision**: `barryvdh/laravel-dompdf` (wraps `dompdf/dompdf`).

**Rationale**: No PDF library is currently installed in this project
(confirmed via `composer.json` search). `laravel-dompdf` is the de facto
standard for Laravel, requires no external binary/service (pure PHP), and is
sufficient for the invoice/credit-note templates (Blade view → PDF, no
complex CSS/JS needed). Rendering happens inside a queued job
(`RenderInvoicePdfJob`), so dompdf's synchronous-render performance
characteristics are acceptable.

**Alternatives considered**:
- `spatie/browsershot` (headless Chrome) — higher fidelity CSS but requires
  Node/Puppeteer in the deploy environment; unjustified operational
  complexity for a tabular invoice document.
- `mpdf/mpdf` — comparable to dompdf; no material advantage for this use
  case, and dompdf has a first-party Laravel wrapper already idiomatic to
  this codebase's other file-generation needs (exports).

**Action required before implementation**: `composer require
barryvdh/laravel-dompdf` must be run (not run automatically per project
convention — flagged for the user to execute, or executed only when
explicitly authorized).

## Reused patterns from Refund/Payment (no new research needed)

- **Event-driven cross-module trigger**: `Payment` already fires domain
  events on capture; `Refund` already fires them on settlement. Invoice
  subscribes via `IssueInvoiceOnOrderPaid` / `IssueCreditNoteOnRefundSettled`
  listeners bound in `EventServiceProvider`, consistent with how `Refund`
  itself listens to Payment's webhook-confirmed state.
- **Vendor dual-scoping and PII redaction**: identical join pattern already
  implemented in `Order`/`Refund` vendor surfaces — reused verbatim per the
  spec's Assumptions section, not redesigned.
- **Money precision**: `DECIMAL(12,2)` + bcmath, matching Order/Payment/Refund
  exactly — no new research needed.
- **Translatable line items**: `astrotomic/laravel-translatable`, the
  project-wide standard, applied to `InvoiceItemTranslation` the same way
  every other translated entity in this codebase is structured.

All `NEEDS CLARIFICATION` markers from the Technical Context are resolved by
the above.
