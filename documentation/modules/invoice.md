# Invoice Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — `Modules/Invoice/` ships all 4 API surfaces.
> Specced and built as `078-invoice-module` (originally reserved as
> `076-invoice`; the slug moved when `create-new-feature.sh` auto-numbered
> the spec-kit run), Tier 8 — Finance, per
> [`specs/SPEC-KIT-BACKLOG.md`](../../specs/SPEC-KIT-BACKLOG.md). See the
> [Module Status Matrix](../README.md#module-status-matrix).
>
> **Reshaped by `079-multi-vendor-checkout` (2026-09-04):** invoices are
> issued **at checkout time**, before payment — `InvoiceService::
> issueForOrders(array $orders, int $userId, string $idempotencyKey): Invoice`
> is called from `CheckoutService` inside the placement transaction and covers
> 1..N per-vendor orders under one umbrella invoice (the old
> `issueForOrder(Order)` and the queued `IssueInvoiceOnOrderPaid` listener are
> deleted). Children are linked via **`orders.invoice_id`** (Order now holds an
> FK into Invoice — the polymorphic `invoiceable_type/id` pair is nullable and
> reserved for a future non-Order invoiceable). Checkout idempotency identity
> lives on `invoices.idempotency_key` (unique per tenant + buyer). Payment
> targets the invoice (`payments.invoice_id`, `order_id` nullable), and this
> module listens to `PaymentSucceeded` (mark paid), `OrderCancelled`
> (auto-cancel when every child order is cancelled), and `RefundSucceeded`
> (credit note). The user-guard `POST /invoices/{invoice}/orders/{order}/cancel`
> endpoint is the buyer's only order-level write since `Modules/Order`'s buyer
> routes were removed. See [order.md](order.md) and [payment.md](payment.md).

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Invoice` |
| Status | Implemented |
| Priority | P1 — issued by checkout for every placement; legal/tax document layer |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` |
| Route files | `Modules/Invoice/routes/{admin-api,tenant-api,vendor-api,api}.php` (the user surface lives in `api.php`) |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/vendor/v1/...`, `/api/user/v1/...` |

## 2. Responsibility

Invoice owns the **legal and tax document** produced from a commercial event —
the tenant-branded, sequentially-numbered, immutable record a buyer keeps and a
tax authority audits. It owns `Invoice`, `InvoiceItem`, `CreditNote`, the
per-tenant number sequences, the rendered PDF, and the tax snapshot as-charged.

It explicitly does **not** own:

- **Pricing or totals.** `Order` already computes and freezes every total
  (`050`'s REQ-050-005). Invoice *transcribes* those numbers (summed verbatim
  across the N child orders); it never recalculates them. This is the single
  most important boundary in this design — an invoice that computes its own
  totals is a second source of truth for money, and the two will drift.
- **Money movement.** `Payment` captures; `Refund` returns. Invoice observes
  both and reflects them as document state.
- **Tax rules.** `Tax` (`054`) decides rates. Invoice stores the blended rate
  that was actually applied, as a snapshot, so a later rate change never
  rewrites history.

### Why a separate document at all

The obvious objection is that an order already has frozen line items, frozen
totals, and a number — so an invoice looks like a redundant copy. That is true
of the *arithmetic*, and it is exactly why this module must not re-derive it.
What an order cannot be is a **legal document**, for four reasons:

1. **Gapless sequential numbering per issuer.** Most VAT regimes require
   invoice numbers to be sequential with no gaps within the issuing entity.
   Order numbers here are `{tenant_id}-{YYYYMM}-{count+1}` derived from a
   `COUNT(*)` — that is neither gapless under concurrency nor safe to renumber.
2. **One legal document per purchase, regardless of vendor split.** A
   multi-vendor checkout produces N internal orders but one document the buyer
   is told about and one amount they owe.
3. **Corrections are documents, not edits.** A refund does not amend an
   invoice; it produces a **credit note** with its own number.
4. **The document must survive the order's own evolution.** Order records what
   the shop did; the invoice records what the customer was told, in the tenant's
   branding and language, at that moment.

### Why a module rather than part of Payment

The Edge platform (prior art for this design) keeps `Invoice` inside its
`Payment` module. That works there because Edge has one invoicing pattern.
Here, invoicing is polymorphic from day one — orders now, subscriptions and
settlement statements later — and it depends on `Tax` and `Currency`, which
`Payment` does not. Folding it into `Payment` would make Payment depend on Tax
transitively and would put a document renderer inside a gateway module. A
separate module keeps `Payment` about money movement and `Invoice` about
documents.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/...` | Read-only cross-tenant oversight; number-sequence integrity reports |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | View, cancel, export invoices and credit notes for own tenant; download PDFs; configure invoice branding/terms |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/...` | Read-only listing of invoices containing their own lines (via denormalized `invoice_items.vendor_id`); buyer PII redacted to name + address, no money totals |
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | View/download own invoices and credit notes; cancel one child order of an own invoice |

Issuance is **not** an API action — it happens inside checkout. The
`invoices.issue` tenant permission key exists in config but no endpoint uses it
(reserved for a future manual-issuance surface).

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` comes from resolved context — never the request body.
- Cross-tenant access returns **404, not 403**.
- **`invoice_number` is unique per tenant, not globally** — each tenant is a
  separate issuing entity with its own sequence. A global sequence would leak
  platform-wide volume to every tenant through the gaps in their own numbering.
- **Checkout idempotency uniqueness is `(tenant_id, user_id, idempotency_key)`**
  — scoped to the buyer, so two different buyers can never collide on the same
  key, and a replay by the same buyer returns the original invoice.
- Vendor-surface queries are dual-scoped (`vendor_id` via the denormalized
  `invoice_items.vendor_id` + resolved `tenant_id` + `approved` link in
  `tenant_vendors`), reusing the pattern from `047`/`049`/`050`/`052` — a
  vendor sees their own lines, never the whole invoice, and never sibling
  vendors' lines of a shared invoice.
- Number sequences are themselves tenant-scoped rows; the lock is taken per
  `(tenant_id, series, period)`, so one tenant's issuance never blocks another's.

## 5. Architecture

```
Controller → InvoiceServiceInterface → InvoiceService → InvoiceRepository → Invoice
                                    ↘ InvoiceNumberGenerator (sequence table + row lock)
                                    ↘ RenderInvoicePdfJob / RenderCreditNotePdfJob (queued, dompdf)
                                    ↘ CreditNoteService (one note per settled refund)
```

Follows [base-module.md](base-module.md).

## 6. Models & Tables

| Model | Table | tenant_id | Notes |
|---|---|---|---|
| `Invoice` | `invoices` | ✅ FK → `tenants`, cascade | per-tenant unique `invoice_number`; `orders()` + `payments()` hasMany; immutable once issued |
| `InvoiceItem` | `invoice_items` | — (scoped via parent) | line snapshot incl. `tax_rate` as-charged; denormalized `vendor_id` at issue time (the vendor scoping key) |
| `InvoiceItemTranslation` | `invoice_item_translations` | — | `astrotomic/laravel-translatable` — the buyer's document renders in the buyer's language |
| `CreditNote` | `credit_notes` | ✅ FK → `tenants`, cascade | own number series; references the invoice it corrects and the `refund_id` that caused it |
| `CreditNoteItem` | `credit_note_items` | — (scoped via parent) | mirrors `refund_items`, incl. the tax split |
| `InvoiceNumberSequence` | `invoice_number_sequences` | ✅ | `(tenant_id, series, period)` → `last_number`; row-locked on issue |
| `InvoiceSetting` | `invoice_settings` | ✅ FK → `tenants`, cascade, unique | one row per tenant; `is_enabled`, `numbering_reset`, issuer branding fields feeding `issuer_snapshot` |

### `invoices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `invoice_number` | varchar(100) | **unique per tenant**, gapless within `(tenant_id, series, period)` |
| `series` | varchar(20) | default `standard`; `standard` / `credit_note` / `proforma` |
| `invoiceable_type` / `invoiceable_id` | varchar / bigint unsigned | **nullable** — legacy polymorphic pair, unused for orders (they link via `orders.invoice_id`); reserved for a future non-Order invoiceable |
| `user_id` | bigint unsigned | nullable; the billed party; FK → users, null on delete |
| `idempotency_key` | varchar(255) | nullable; **unique per `(tenant_id, user_id)`** — the once-per-checkout identity |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` / `discount_total` / `tax_total` / `shipping_total` / `grand_total` | decimal(12,2) | **transcribed from the child orders, never recomputed** |
| `tax_rate` | decimal(5,2) | blended rate snapshot at issue time (display-only) |
| `billing_snapshot` | json | billed party name/address/phone, frozen at issue from the first child order's billing (or shipping) address |
| `issuer_snapshot` | json | tenant legal name/tax registration/address/footer terms, frozen at issue from `invoice_settings` |
| `status` | unsignedTinyInteger | default `1`; maps to the **int-backed** `InvoiceStatus` (see §7) |
| `issued_at` / `due_at` / `paid_at` | timestamp | nullable |
| `pdf_path` | varchar | nullable; rendered asynchronously |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `(tenant_id, status)`, `(tenant_id, issued_at)`,
`(invoiceable_type, invoiceable_id)`, `(tenant_id, user_id)`.
Uniques: `(tenant_id, invoice_number)`,
`(tenant_id, user_id, idempotency_key)` as `invoices_tenant_user_idempotency_unique`.

**Cross-table FKs owned by this migration** (columns exist on the earlier
tables, unconstrained): `orders.invoice_id`, `payments.invoice_id`, and
`payment_intents.invoice_id` all get RESTRICT foreign keys into `invoices`
here — ledger rows must never vanish by cascade if an invoice were removed.
Invoice runs late in `config/modules.php`'s module order precisely so these
columns already exist.

### `invoice_number_sequences`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `series` | varchar(20) | `standard`, `credit_note`, … |
| `period` | char(6) | `YYYYMM`, `Y?00` for yearly, or `000000` for never-reset |
| `last_number` | unsigned integer | default `0` |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, series, period)`.

## 7. Enums & State Machines

| Enum | Backing | Values |
|---|---|---|
| `InvoiceStatus` | **int** | `1` draft, `2` issued, `3` paid, `4` partially_paid, `5` cancelled, `6` credited, `7` partially_credited. Exposes `cancellableValues(): [1, 2]`. |
| `InvoiceSeries` | string | `standard` (`INV`), `credit_note` (`CN`), `proforma` (`PF`, reserved — no endpoint) |
| `InvoiceNumberingReset` | int | `1` never (period `000000`), `2` yearly (`Y?00`), `3` monthly (`YYYYMM`, the default) |

```
checkout ──issueForOrders()──▶ issued ──PaymentSucceeded──▶ paid
                                 │                           │
                                 │                           └─refund settled──▶ partially_credited ──▶ credited
                                 │                            (via CreditNoteService, one note per refund)
                                 └─cancel() ──▶ cancelled     ◀── also auto-fired when the
                                    (only while draft/issued)     LAST child order is cancelled
```

- Invoices are born `issued` (never `draft` in the checkout path). **`issued`
  is immutable** — no line, total, tax rate, or snapshot ever changes again.
- There is no `issued → draft` transition. A mistaken invoice is `cancelled`
  (if never paid) or corrected by a credit note (if paid). This is what keeps
  the number sequence honest.
- **`CancelInvoiceWhenAllOrdersCancelled`** auto-cancels an issued invoice when
  its last non-cancelled child order goes away; a paid invoice is never touched
  here — paid money is corrected by credit notes only (REQ-078-007).
- `cancelled` **does not free the number.** Gapless means the number stays
  consumed and the document stays retrievable, marked cancelled. Payment
  initiation refuses a cancelled invoice.

## 8. Services & Contracts

| Contract | Method | Purpose |
|---|---|---|
| `InvoiceServiceInterface` | `issueForOrders(array $orders, int $userId, string $idempotencyKey): Invoice` | Transcribe 1..N vendor-split orders' frozen totals (summed verbatim) into one issued invoice; idempotent on `(tenant, user, key)`; called from `CheckoutService` at checkout time |
| | `cancel(Invoice $invoice, string $reason): Invoice` | Only while `draft`/`issued` (`cancellableValues()`); number never reused; throws `InvalidInvoiceTransitionException` (self-rendering 422) otherwise |
| | `render(Invoice $invoice): string` | Dispatch `RenderInvoicePdfJob`, return a tracking id |
| | `list` / `listGlobal` / `listForUser` / `listForVendor` / `findForTenant` / `findGlobal` / `findForUser` | Surface-scoped reads (vendor variant eager-loads only that vendor's items) |
| | `getOrCreateSettings` / `updateSettings` | Back `GET\|PUT /invoice-settings` (first-or-create with monthly reset default) |
| `CreditNoteServiceInterface` | `issueForRefund(Refund $refund): CreditNote` | One credit note per settled refund, carrying its tax split; flips the invoice to `partially_credited`/`credited`; auto-renders the credit-note PDF |
| `InvoiceNumberGeneratorInterface` | `next(int $tenantId, string $series): string` | Gapless allocation under concurrency |

### Gapless numbering under concurrency

Naïve approaches all fail: `COUNT(*) + 1` races, `MAX(number) + 1` races, and
an auto-increment id produces gaps on rollback. The workable pattern (prior art:
Edge's `InvoiceNumberGenerator`) is a **dedicated sequence table with a row
lock**:

1. `SELECT ... FOR UPDATE` the `(tenant_id, series, period)` row (created on
   demand; a duplicate-key race on first insert falls back to a locked re-select).
2. Increment `last_number` and read it back.
3. Format `"{PREFIX}-{period}-{6-digit number}"`, e.g. `INV-202609-000001`.

Two adaptations for this platform:

- **Lock per tenant, not globally** — a global lock would serialize issuance
  across every tenant on the platform.
- **The sequence transaction is short and self-contained** (`next()` commits
  its own increment) even though issuance itself now runs inside checkout's
  placement transaction — so the lock is never held across inventory work.
  A gapless sequence means a failed issue must **not** silently skip a number,
  which is why issuance is synchronous in checkout rather than fire-and-forget
  in a retrying job.

`Admin\InvoiceSequenceController@integrity` exposes a gap report per
`(tenant_id, series, period)`: expected `LIKE '{PREFIX}-{period}-%'` document
count vs. the sequence's `last_number`.

## 9. ACL Permissions

| File | Keys |
|---|---|
| `Modules/Invoice/config/acl.php` | `invoices.show`, `invoices.export` |
| `Modules/Invoice/config/tenant_acl.php` | `invoices.show`, `invoices.issue` *(defined, no endpoint yet)*, `invoices.cancel`, `invoices.export`, `credit-notes.show`, `invoice-settings.manage` |
| `Modules/Invoice/config/vendor_acl.php` | `invoices.show` (own lines only) |

## 10. API Endpoints

> Live. Full contracts (permissions, error shapes) in
> [`specs/078-invoice-module/contracts/endpoints.md`](../../specs/078-invoice-module/contracts/endpoints.md).

### Admin — `/api/admin/v1/` (guard `admin-api`)
`GET /invoices`, `GET /invoices/{invoice}` (cross-tenant, read-only),
`GET /invoice-sequences/integrity` (gap report, optional `?tenant_id=`).

### Tenant — `/api/tenant/v1/` (guard `tenant-api`)
`GET /invoices`, `GET /invoices/{invoice}`, `POST /invoices/{invoice}/cancel`,
`GET /invoices/{invoice}/pdf`, `GET /invoices/export`,
`GET /credit-notes`, `GET /credit-notes/{creditNote}`, `GET /credit-notes/{creditNote}/pdf`,
`GET|PUT /invoice-settings`.

### Vendor — `/api/vendor/v1/` (guard `vendor-api`)
`GET /invoices` — own lines only (dual-scoped by denormalized `invoice_items.vendor_id`
+ resolved tenant), buyer PII redacted to name + address, no totals.

### User — `/api/user/v1/` (guard `user-api`)
`GET /invoices`, `GET /invoices/{invoice}` *(079: the buyer's only
order-level detail view, nests the per-vendor order breakdown)*,
`GET /invoices/{invoice}/pdf`, `GET /credit-notes`,
`POST /invoices/{invoice}/orders/{order}/cancel` *(079: cancels one
child order without affecting siblings; delegates to
`OrderServiceInterface::updateStatus()` cross-module. This is the buyer's
only order-level write now that `Modules/Order`'s buyer routes are gone)*.

PDF endpoints follow one convention on both surfaces: `200` + streamed file
once `pdf_path` is set, otherwise `202 {status: "pending"}`.

## 11. Business Rules

- **Totals are transcribed, never recomputed.** An issued invoice's totals equal
  the **sum of its child orders'** frozen totals exactly (bcmath additions of
  already-frozen figures). Any discrepancy is a bug, and is worth an explicit
  test.
- **Issued at checkout, before payment.** The document exists the moment the
  orders do — with `status = issued`, not `paid`. Payment only moves it to
  `paid` (`MarkInvoicePaidOnPaymentSucceeded`, idempotent, row-locked; never
  touches `orders.status`).
- **Issued invoices are immutable.** Including when an order is later refunded —
  the refund appears as a credit note, not as an edit. This is the
  same "preserve the original contractual document" rule that
  [refund.md](refund.md) applies to order totals.
- **Numbers are gapless per `(tenant_id, series, period)`** and never reused,
  including for cancelled invoices.
- **Tax rate is a snapshot.** A later change to a tax rate never alters an
  issued document.
- **Auto-cancellation is sibling-aware.** Cancelling one child order keeps the
  invoice issued while any sibling lives; the invoice is cancelled only when
  the last non-cancelled order goes. Redeliveries are idempotent no-ops.
- **One credit note per settled refund**, carrying that refund's per-line
  `amount` + `tax_amount` split verbatim; the invoice flips to
  `partially_credited`/`credited` accordingly.
- Money columns are `DECIMAL(12,2)` with `bcmath`, matching Order/Payment/Refund.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `InvoiceIssued` (`$invoice`) | after `issueForOrders` commits | — |
| Event | `CreditNoteIssued` | after a credit note is issued | — |
| Listener | `MarkInvoicePaidOnPaymentSucceeded` | `PaymentSucceeded` (invoice-level payments only) | `default`, queued, afterCommit |
| Listener | `CancelInvoiceWhenAllOrdersCancelled` | `OrderCancelled` (auto-cancel when no live sibling remains) | `default`, queued, afterCommit, tries 3 |
| Listener | `IssueCreditNoteOnRefundSettled` | `RefundSucceeded` | `default`, queued, afterCommit, tries 3 |
| Job | `RenderInvoicePdfJob` | `InvoiceService::render()` | `default`, tries 3 |
| Job | `RenderCreditNotePdfJob` | credit-note issue | `default`, tries 3 |
| Job | `ExportInvoicesJob` | tenant export endpoint | `exports` (streamed CSV with CSV-injection guard) |
| Notification | `InvoiceAvailableNotification` | after an invoice PDF renders | `default` (mail + database) |

PDF rendering uses `barryvdh/laravel-dompdf` with a graceful-degradation guard:
if the package is absent the jobs log a warning and skip instead of failing.

> **Known gap — invoice PDFs have no automatic trigger.** Nothing dispatches
> `RenderInvoicePdfJob` on issuance or on the PDF endpoints; the job only runs
> when `InvoiceService::render()` is invoked programmatically, so `GET
> …/invoices/{id}/pdf` answers `202 pending` until something calls it.
> Credit-note PDFs, by contrast, render automatically on issue.
> <!-- TODO: verify intended trigger (issuance listener vs. on-demand endpoint) -->

## 13. Dependencies

- **Requires:** `Order` (050, consumed at issue time; Order also holds the
  `invoice_id` FK, so the dependency is bidirectional), `Payment` (051, event +
  FKs), `Refund` (052, credit-note trigger), `Currency` (056, FK), `Tenant`,
  `User`, `Core`.
- **Enables:** `Reports` (064) invoice/tax reporting; `Subscription` (planned)
  reuses the polymorphic `invoiceable`; `SettlementPayout` (058) may issue
  self-billed vendor statements against the same numbering machinery.

## 14. Forward-Compatible Hooks — delivered

The hooks 078 required from Payment/Refund all shipped: `refund_items.tax_amount`
(per-line tax split), `payments.refunded_amount`/`refunded_at`,
`orders.paid_at`, and `orders.refunded_total` +
`order_items.refunded_amount`/`refunded_qty`. `credit_notes.refund_id` rides on
Refund's immutable per-leg refund rows, and invoice status derivation
(`partially_credited`/`credited`) reads Refund's sync caches.

## 15. Deferred within this module

Recorded so scope stays honest:

- **Installment invoices** (`installment_number`, `installment_due_date`,
  mark-as-paid) — prior art exists in Edge, but B2C marketplace relevance is
  low until B2B/net-terms selling is on the roadmap.
- **Per-line six-state status mirroring the header status** — Edge does this
  (`InvoiceItemStatusEnum` mirrors `InvoiceStatus`). This platform gets the same
  answer more cheaply from `order_items.refunded_amount`/`refunded_qty`, so it
  is deliberately not copied.
- **Invoice and invoice-line Excel exports** — reuse the existing queued-export
  convention when built; not a design question.
- **Proforma invoices and dunning/aging** — the `series` column and `due_at` are
  there so neither needs a schema change later.
- **Self-billed vendor settlement statements** — belongs to
  `SettlementPayout` (058); noted only so the numbering machinery isn't
  designed in a way that excludes it.

## 16. Acceptance Criteria

Pinned by `Modules/Invoice/tests/Feature/`:

- `InvoiceIssuanceTest` — transcribed totals match the orders verbatim with
  `status = issued`; issuance is idempotent per idempotency key (same invoice
  and number on replay) and per-buyer scoped (a second buyer reusing a key gets
  a distinct invoice); invoice items transcribe order lines; consecutive
  checkouts get distinct gapless numbers; N orders issue under one invoice with
  summed totals.
- `CancelInvoiceWhenAllOrdersCancelledTest` — the listener is registered;
  cancelling one of two orders leaves the invoice issued; cancelling both
  cancels the invoice and payment initiation then refuses; an order without an
  invoice is ignored; a paid invoice is never auto-cancelled; redelivery is an
  idempotent no-op.
- `InvoiceNumberGeneratorConcurrencyTest` / `InvoiceSequenceIntegrityTest` —
  concurrent issuances produce consecutive numbers with no gap and no duplicate;
  issuance for a different tenant is not blocked.
- `InvoiceImmutabilityTest` — no API path mutates an `issued` invoice's lines,
  totals, or tax rate.
- `IssueCreditNoteOnRefundSettledTest` / `PartialOrderCancellationCreditNoteTest`
  — a settled refund produces exactly one credit note whose
  `SUM(amount + tax_amount)` equals the refund's amount, and the invoice moves
  to `partially_credited`/`credited`.
- `UserInvoiceAccessTest` — a tenant-A request for a tenant-B invoice (or
  another buyer's invoice) receives **404**.
- `VendorInvoiceLinesRedactionTest` — a vendor admin sees only their own lines
  and never the buyer's email or phone.

## 17. Related Docs

- Modules: [order.md](order.md), [payment.md](payment.md),
  [refund.md](refund.md), [tax.md](tax.md), [currency.md](currency.md),
  [settlement-payout.md](settlement-payout.md)
- Planning: [planning/15-tax-strategy.md](../planning/15-tax-strategy.md)
- Spec-kit: [`specs/078-invoice-module/spec.md`](../../specs/078-invoice-module/spec.md),
  [plan.md](../../specs/078-invoice-module/plan.md),
  [data-model.md](../../specs/078-invoice-module/data-model.md),
  [contracts/endpoints.md](../../specs/078-invoice-module/contracts/endpoints.md),
  [tasks.md](../../specs/078-invoice-module/tasks.md);
  `specs/079-multi-vendor-checkout/` for the checkout-time issuance redesign
