# Invoice Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — `Modules/Invoice/` ships all 4 API surfaces.
> Specced and built as `078-invoice-module` (originally reserved as
> `076-invoice`; the slug moved when `create-new-feature.sh` auto-numbered
> the spec-kit run), Tier 8 — Finance, per
> [`specs/SPEC-KIT-BACKLOG.md`](../../specs/SPEC-KIT-BACKLOG.md). See the
> [Module Status Matrix](../README.md#module-status-matrix).
>
> Sections 1–17 below reflect what is actually built, with one schema
> addition not originally in this design: `invoice_settings` (one row per
> tenant, backing `GET|PUT /invoice-settings`) — see
> `specs/078-invoice-module/data-model.md`.
>
> **Runtime status (2026-09-04):** schema is live — all 7 tables migrated
> into `cartjoin_db` via `php artisan module:migrate-fresh-ordered` (the
> module had to be added to `config/modules.php`'s `module_order` array
> first; it was silently skipped otherwise). `barryvdh/laravel-dompdf` is
> installed, so `RenderInvoicePdfJob`/`RenderCreditNotePdfJob` render real
> PDFs rather than logging a no-op.
>
> **Superseded by `079-multi-vendor-checkout` (2026-09-04):** the design
> below (§2, §6, §8) described Invoice as strictly downstream of Order —
> `invoiceable_type/id` pointing at exactly one Order, issued by a queued
> listener reacting to `PaymentSucceeded`. That is no longer how this
> module works. **Read this correction before trusting §2/§6/§8's prose:**
> - Issuance moved from post-payment to **checkout time** —
>   `InvoiceService::issueForOrders(array $orders, int $userId, string
>   $idempotencyKey): Invoice` (replaces `issueForOrder(Order $order):
>   Invoice`) is called directly from `CheckoutService`, inside the same
>   transaction that creates the order(s). `IssueInvoiceOnOrderPaid` is
>   deleted; `MarkInvoicePaidOnPaymentSucceeded` replaces its role
>   (transitions invoice + orders to `paid` together, doesn't issue).
> - An invoice's children are read via **`orders.invoice_id`** (a plain
>   one-to-many FK on Order — Order now depends on Invoice, not just the
>   reverse), not `invoiceable_type`/`invoiceable_id`, which is now
>   **nullable** and reserved for a future non-Order invoiceable (e.g.
>   Subscription).
> - One checkout can produce **1..N `Order` rows** (one per vendor,
>   grouped from the cart) under **one invoice** — an invoice is no longer
>   guaranteed to have exactly one child order. `invoices.idempotency_key`
>   (new, unique per tenant) is the once-per-checkout identity.
> - Payment targets the invoice (`payments.invoice_id`, `order_id`
>   nullable) — one payment covers every child order.
> - The user-guard `POST /invoices/{invoice}/orders/{order}/cancel`
>   endpoint is new (see §10) — the buyer's only order-level write, since
>   `Modules/Order`'s buyer routes were removed.
>
> See `specs/079-multi-vendor-checkout/` (spec, plan, data-model,
> contracts, tasks) for the full design and
> `specs/079-multi-vendor-checkout/tasks.md`'s Implementation Status note
> for exactly what shipped vs. what's still pending. Feature tests exist
> for both 078 and 079 but have not been executed — see
> `specs/078-invoice-module/tasks.md`'s Implementation Status note for
> 078's own fixes-during-implementation list.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Invoice` |
| Status | Planned (spec `076-invoice`, Tier 8 — Finance) |
| Priority | P2 — not required for checkout; required before a tenant can trade in a VAT jurisdiction |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` |
| Route files | `Modules/Invoice/routes/{admin,tenant,vendor,user}-api.php` |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/vendor/v1/...`, `/api/user/v1/...` |

## 2. Responsibility

Invoice owns the **legal and tax document** produced from a commercial event —
the tenant-branded, sequentially-numbered, immutable record a buyer keeps and a
tax authority audits. It owns `Invoice`, `InvoiceItem`, `CreditNote`, the
per-tenant number sequences, the rendered PDF, and the tax snapshot as-charged.

It explicitly does **not** own:

- **Pricing or totals.** `Order` already computes and freezes every total
  (`050`'s REQ-050-005). Invoice *transcribes* those numbers; it never
  recalculates them. This is the single most important boundary in this design
  — an invoice that computes its own totals is a second source of truth for
  money, and the two will drift.
- **Money movement.** `Payment` captures; `Refund` returns. Invoice observes
  both and reflects them as document state.
- **Tax rules.** `Tax` (`054`) decides rates. Invoice stores the rate that was
  actually applied, as a snapshot, so a later rate change never rewrites
  history.

### Why a separate document at all

The obvious objection is that an order already has frozen line items, frozen
totals, and a number — so an invoice looks like a redundant copy. That is true
of the *arithmetic*, and it is exactly why this module must not re-derive it.
What an order cannot be is a **legal document**, for four reasons:

1. **Gapless sequential numbering per issuer.** Most VAT regimes require
   invoice numbers to be sequential with no gaps within the issuing entity.
   Order numbers here are `{tenant_id}-{YYYYMM}-{count+1}` derived from a
   `COUNT(*)` — that is neither gapless under concurrency nor safe to renumber.
2. **Issuance is an event distinct from placement.** An order exists the moment
   a cart is converted, including for an unpaid or ultimately-cancelled order.
   An invoice should exist when there is something to charge for.
3. **Corrections are documents, not edits.** A refund does not amend an
   invoice; it produces a **credit note** with its own number. Without this,
   refunds have no legal representation at all — which is the current state.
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
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | Issue, view, re-render, export invoices and credit notes for own tenant; configure invoice branding/terms |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/...` | Read-only view of invoice lines for own products in the active tenant workspace; buyer PII redacted per `050`'s policy (name + shipping address only) |
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | View and download own invoices and credit notes |

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` comes from resolved context — never the request body.
- Cross-tenant access returns **404, not 403**.
- **`invoice_number` is unique per tenant, not globally** — each tenant is a
  separate issuing entity with its own sequence. A global sequence would leak
  platform-wide order volume to every tenant through the gaps in their own
  numbering.
- Vendor-surface queries are dual-scoped (`vendor_id` derived by join through
  product ownership + resolved `tenant_id` + `approved` link in
  `tenant_vendors`), reusing the pattern from `047`/`049`/`050`/`052` — a
  vendor sees their own lines, never the whole invoice.
- Number sequences are themselves tenant-scoped rows; the lock is taken per
  `(tenant_id, series)`, so one tenant's issuance never blocks another's.

## 5. Architecture

```
Controller → InvoiceServiceInterface → InvoiceService → InvoiceRepository → Invoice
                                    ↘ InvoiceNumberGenerator (sequence table + row lock)
                                    ↘ InvoiceRenderer (PDF, queued)
```

Follows [base-module.md](base-module.md).

## 6. Models & Tables

| Model | Table | tenant_id | Notes |
|---|---|---|---|
| `Invoice` | `invoices` | ✅ FK → `tenants`, cascade | polymorphic `invoiceable`; per-tenant unique `invoice_number`; immutable once issued |
| `InvoiceItem` | `invoice_items` | — (scoped via parent) | line snapshot incl. `tax_rate` as-charged; denormalized `vendor_id` at issue time |
| `InvoiceItemTranslation` | `invoice_item_translations` | — | `astrotomic/laravel-translatable` — the buyer's document renders in the buyer's language |
| `CreditNote` | `credit_notes` | ✅ FK → `tenants`, cascade | own number series; references the invoice it corrects and the `refund_id` that caused it |
| `CreditNoteItem` | `credit_note_items` | — (scoped via parent) | mirrors `refund_items`, incl. the tax split |
| `InvoiceNumberSequence` | `invoice_number_sequences` | ✅ | `(tenant_id, series, period)` → `last_number`; row-locked on issue |
| `InvoiceSetting` | `invoice_settings` | ✅ FK → `tenants`, cascade, unique | one row per tenant; `is_enabled`, `numbering_reset`, issuer branding fields feeding `issuer_snapshot`. Added during `078-invoice-module` — not in the original design's table list, required by §10's `GET|PUT /invoice-settings` |

### `invoices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `invoice_number` | varchar(100) | **unique per tenant**, gapless within `(tenant_id, series, period)` |
| `series` | varchar(20) | default `standard`; separates e.g. proforma from tax invoices |
| `invoiceable_type` / `invoiceable_id` | varchar / bigint unsigned | polymorphic — `order` today; `subscription`, `settlement` later |
| `user_id` | bigint unsigned | nullable; the billed party |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` / `discount_total` / `tax_total` / `shipping_total` / `grand_total` | decimal(12,2) | **transcribed from the order, never recomputed** |
| `tax_rate` | decimal(5,2) | snapshot of the headline rate applied at issue time |
| `billing_snapshot` | json | billed party name/address/tax id, frozen at issue |
| `issuer_snapshot` | json | tenant legal name/address/tax registration, frozen at issue |
| `status` | enum(draft, issued, paid, partially_paid, cancelled, credited, partially_credited) | derived from Payment/Refund state |
| `issued_at` / `due_at` / `paid_at` | timestamp | nullable |
| `pdf_path` | varchar | nullable; rendered asynchronously |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `(tenant_id, status)`, `(tenant_id, issued_at)`,
`(invoiceable_type, invoiceable_id)`, `(tenant_id, user_id)`.
Unique: `(tenant_id, invoice_number)`.

### `invoice_number_sequences`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `series` | varchar(20) | `standard`, `credit_note`, … |
| `period` | char(6) | `YYYYMM`, or a fixed sentinel for a never-resetting sequence |
| `last_number` | unsigned integer | default `0` |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, series, period)`.

## 7. Enums & State Machines

| Enum | Backing | Values |
|---|---|---|
| `InvoiceStatus` | string | `draft`, `issued`, `paid`, `partially_paid`, `cancelled`, `credited`, `partially_credited` |
| `InvoiceSeries` | string | `standard`, `credit_note`, `proforma` |

```
draft ──issue()──▶ issued ──payment captured──▶ paid
                     │                            │
                     │                            └─refund settled──▶ partially_credited ──▶ credited
                     └─cancel() (only while unpaid)──▶ cancelled
```

- `draft` may be edited freely. **`issued` is immutable** — no line, total, tax
  rate, or snapshot ever changes again.
- There is no `issued → draft` transition. A mistaken invoice is `cancelled`
  (if never paid) or corrected by a credit note (if paid). This is what keeps
  the number sequence honest.
- `cancelled` **does not free the number.** Gapless means the number stays
  consumed and the document stays retrievable, marked cancelled.

## 8. Services & Contracts

| Contract | Method | Purpose |
|---|---|---|
| `InvoiceServiceInterface` | `issueForOrders(array $orders, int $userId, string $idempotencyKey): Invoice` *(079: replaces `issueForOrder(Order $order): Invoice`)* | Transcribe 1..N vendor-split orders' frozen totals (summed verbatim) into one issued invoice, called from `CheckoutService` at checkout time |
| | `cancel(Invoice $invoice, string $reason): Invoice` | Only while unpaid |
| | `render(Invoice $invoice): string` | Queue PDF generation, return job id |
| `CreditNoteServiceInterface` | `issueForRefund(Refund $refund): CreditNote` | One credit note per settled refund, carrying its tax split |
| `InvoiceNumberGeneratorInterface` | `next(int $tenantId, string $series): string` | Gapless allocation under concurrency |

### Gapless numbering under concurrency

Naïve approaches all fail: `COUNT(*) + 1` races, `MAX(number) + 1` races, and
an auto-increment id produces gaps on rollback. The workable pattern (prior art:
Edge's `InvoiceNumberGenerator`) is a **dedicated sequence table with a row
lock**:

1. `SELECT ... FOR UPDATE` the `(tenant_id, series, period)` row.
2. Increment `last_number` and read it back.
3. Format the number; the lock is held until the caller's transaction commits.

Two adaptations are required for this platform:

- **Lock per tenant, not globally.** Edge locks a single sentinel row because
  it is single-tenant. Here that would serialize invoice issuance across every
  tenant on the platform — a self-inflicted global bottleneck.
- **Issue outside the checkout transaction.** Holding a sequence lock for the
  duration of a checkout (which reserves inventory and calls a gateway) would
  make issuance latency the checkout's latency. Invoices are issued on payment
  capture, in a short transaction of their own.

Note the tension worth deciding explicitly at spec time: a gapless sequence
means a failed issue must **not** silently skip a number, so issuance cannot be
fire-and-forget inside a job that may be retried without care.

## 9. ACL Permissions

| File | Keys |
|---|---|
| `Modules/Invoice/config/acl.php` | `invoices.show`, `invoices.export` |
| `Modules/Invoice/config/tenant_acl.php` | `invoices.show`, `invoices.issue`, `invoices.cancel`, `invoices.export`, `credit-notes.show`, `invoice-settings.manage` |
| `Modules/Invoice/config/vendor_acl.php` | `invoices.show` (own lines only) |

## 10. API Endpoints

> Live. Full contracts (permissions, error shapes) in
> [`specs/078-invoice-module/contracts/endpoints.md`](../../specs/078-invoice-module/contracts/endpoints.md).

### Admin — `/api/admin/v1/` (guard `admin-api`)
`GET /invoices`, `GET /invoices/{invoice}` (cross-tenant, read-only),
`GET /invoice-sequences/integrity` (gap report).

### Tenant — `/api/tenant/v1/` (guard `tenant-api`)
`GET /invoices`, `GET /invoices/{invoice}`, `POST /invoices/{invoice}/cancel`,
`GET /invoices/{invoice}/pdf`, `GET /invoices/export`,
`GET /credit-notes`, `GET /credit-notes/{creditNote}`, `GET /credit-notes/{creditNote}/pdf`,
`GET|PUT /invoice-settings`.

### Vendor — `/api/vendor/v1/` (guard `vendor-api`)
`GET /invoices` — own lines only (dual-scoped by denormalized `invoice_items.vendor_id`
+ resolved tenant), buyer PII redacted to name + shipping address.

### User — `/api/user/v1/` (guard `user-api`)
`GET /invoices`, `GET /invoices/{invoice}` *(079: added — the buyer's only
order-level detail view, nests the per-vendor order breakdown)*,
`GET /invoices/{invoice}/pdf`, `GET /credit-notes`,
`POST /invoices/{invoice}/orders/{order}/cancel` *(079: new — cancels one
child order without affecting siblings; delegates to
`OrderServiceInterface::updateStatus()` cross-module. This is the buyer's
only order-level write now that `Modules/Order`'s buyer routes are gone)*.

PDF endpoints follow one convention on both surfaces: `200` + streamed file
once `pdf_path` is set, otherwise `202 {status: "pending"}`.

## 11. Business Rules

- **Totals are transcribed, never recomputed.** An issued invoice's totals equal
  its order's frozen totals exactly. Any discrepancy is a bug, and is worth an
  explicit test.
- **Issued invoices are immutable.** Including when the order is later partially
  refunded — the refund appears as a credit note, not as an edit. This is the
  same "preserve the original contractual document" rule that
  [refund.md](refund.md) applies to order totals.
- **Numbers are gapless per `(tenant_id, series, period)`** and never reused,
  including for cancelled invoices.
- **Tax rate is a snapshot.** A later change to a tax rate never alters an
  issued document.
- **One credit note per settled refund**, carrying that refund's per-line
  `amount` + `tax_amount` split verbatim.
- Money columns are `DECIMAL(12,2)` with `bcmath`, matching Order/Payment/Refund.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `InvoiceIssued` | after issue | — |
| Event | `CreditNoteIssued` | after a refund settles | — |
| Job | `RenderInvoicePdfJob` | after issue | `default` |
| Job | `ExportInvoicesJob` | tenant export | `exports` |
| Notification | Invoice available | after PDF renders | `default` |

## 13. Dependencies

- **Requires:** `Order` (050), `Payment` (051), `Refund` (052), `Tax` (054),
  `Currency` (056), `Tenant`, `Core`.
- **Enables:** `Reports` (064) invoice/tax reporting; `Subscription` (planned)
  reuses the polymorphic `invoiceable`; `SettlementPayout` (058) may issue
  self-billed vendor statements against the same numbering machinery.

## 14. Forward-Compatible Hooks (required from 051/052 *now*)

These are the reason this document exists before the module does. Each is cheap
today and expensive-to-impossible to add retroactively:

| Hook | Owner | Why it can't wait |
|---|---|---|
| `refund_items.tax_amount` (per-line base/tax split) | `052` | A credit note must state its tax. A refund recorded without the split cannot have one reconstructed later — the line's effective tax ratio at refund time is gone. |
| `payments.refunded_amount` / `refunded_at` | `051`/`052` | Invoice status (`paid` → `partially_credited` → `credited`) is derived from these. |
| `orders.paid_at` | `051` | The issuance trigger and the invoice's own `issued_at` derive from when payment actually captured. |
| `orders.refunded_total`, `order_items.refunded_amount`/`refunded_qty` | `052` | Determines whether a credit note is partial or full without re-aggregating the whole ledger. |
| Stable, addressable `Refund` id per settled refund | `052` | `credit_notes.refund_id` is a 1:1 link; refunds that are merged or rewritten in place would break it. |

Nothing else in Invoice's design constrains `051`/`052`.

## 15. Deferred within this module

Recorded so scope stays honest when `076-invoice` is specced:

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

- Two concurrent issuances for the same tenant produce consecutive numbers with
  no gap and no duplicate; issuance for a different tenant is not blocked by
  either.
- An issued invoice's `grand_total` equals its order's `grand_total` exactly.
- No API path mutates an `issued` invoice's lines, totals, or tax rate.
- A settled partial refund produces exactly one credit note whose
  `SUM(amount + tax_amount)` equals the refund's amount.
- A tenant admin of tenant A requesting a tenant-B invoice receives **404**.
- A vendor admin sees only their own lines and never the buyer's email or phone.

## 17. Related Docs

- Modules: [order.md](order.md), [payment.md](payment.md),
  [refund.md](refund.md), [tax.md](tax.md), [currency.md](currency.md),
  [settlement-payout.md](settlement-payout.md)
- Planning: [planning/15-tax-strategy.md](../planning/15-tax-strategy.md)
- Spec-kit: [`specs/078-invoice-module/spec.md`](../../specs/078-invoice-module/spec.md),
  [plan.md](../../specs/078-invoice-module/plan.md),
  [data-model.md](../../specs/078-invoice-module/data-model.md),
  [contracts/endpoints.md](../../specs/078-invoice-module/contracts/endpoints.md),
  [tasks.md](../../specs/078-invoice-module/tasks.md)
