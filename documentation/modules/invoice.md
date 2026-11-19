# Invoice Module

## Assisted order drafts

Tenant operators with `order-drafts.manage` can prepare variant quantities for
an active registered buyer in the store. `GET /api/tenant/v1/order-drafts`
lists the workspace and reports whether new drafts are available.
`POST /api/tenant/v1/order-drafts` accepts `user_id`, `request_key`, and
`items[{variant_id,quantity}]`, plus the optional `remind_buyer` opt-in.
Operators can revoke an open draft through
`POST /api/tenant/v1/order-drafts/{draft}/revoke`.

`INVOICE_ORDER_DRAFT_STOREFRONTS` is a JSON map from explicitly enabled tenant
IDs to their verified storefront origins. Links expire after 24 hours, are
bound to the buyer and store, and require sign-in. When new draft creation is
paused, previously shared open drafts remain serviceable under checkout policy.

The buyer reads `GET /api/user/v1/order-drafts/{draft}`, sends a checkout address
to `POST .../{draft}/quote`, selects a shipping option and requests its quote,
then confirms through `POST .../{draft}/confirm` with the quote revision and
checkout payload. Replays return the existing invoice. A draft uses its own
items and the standard server pricing, shipping, stock, and placement validation.
The price follows current catalog and contract rules. Cart-level coupon and
tender reservations remain with the active buyer basket. Merchants can share
the private draft link with the selected buyer.

Draft reminders are optional. If requested when the draft is prepared, the
buyer can receive one private store-account inbox reminder in the final six
hours of the original 24-hour window. Delivery verifies the draft, recipient,
and current approved store origin. Expired, revoked and placed drafts suppress
unsent reminders. The reminder opens the owning storefront and uses the buyer's
saved locale. Checkout continues to reprice and confirm with the buyer.

The `invoice:draft-reminders` schedule checks due work every five minutes.
Delivery uses the maintenance queue and commits the inbox entry with the
reminder receipt.
The `invoice:draft-reminders` schedule scans every five minutes on the
`maintenance` queue. The receipt and inbox write commit in the same transaction.

The 30-day summary measures created, placed and paid drafts and requested,
sent and suppressed reminders using the draft creation cohort. A later outcome
updates its original cohort while the draft remains in the rolling window.
An empty cohort displays zero counts. Inbox reminders use the store account.
Email and SMS delivery require separate authorization and consent.

## Retained checkout group proof for cohorts

Invoice issuance calls Order's `CohortPurchasePlacementInterface::attachInvoice`
immediately after its tenant-scoped child-order link, inside the same transaction.
This retains the umbrella association even though placement originally created
the Order with a null invoice link. It does not rewrite the original placement
identity. Replays add no second proof; failure rolls back invoice and child links.
Mixed tenant, buyer or currency order arrays are rejected before issuance.
Existing historical rows without placement proof remain uncertain rather than
being reconstructed from mutable current links.

## Checkout and recovery serialization

Checkout resolves an existing invoice by tenant, buyer and idempotency key
before validating the active cart or checking new-sales entitlement. A matching
replay returns the existing invoice even if the basket has expired or the store
has paused new purchases. When entitlement blocks a new checkout, the endpoint
returns HTTP 422 with `errors.code = new_purchases_unavailable` and the
localized `errors.subscription` field. Payment and servicing of existing
invoices use their own authorization.

Placement acquires the existing tenant serialization lock before invoice and
cart locks, then reloads the same tenant/customer cart inside the transaction.
Missing or newly expired carts fail before order creation. The parent cart lock
is retained through item snapshotting and checkout clearing, so a recovery
worker using the same store/cart order cannot accept a stale reminder while a
checkout is being committed. Preflight state is not placement authorization.
Gateway calls still run after commit. Existing-invoice replay retains its prior
short circuit and never starts a second payment.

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
>
> **Checkout now lives here.** A checkout's unit of work is the umbrella
> **invoice**, not the order: one checkout issues one `Invoice`, creates that
> invoice's N vendor-split child `Order`s, and initiates payment **against the
> invoice**. Orchestrating that from `Modules/Order` meant the module that owns
> a *part* drove the transaction that produces the *whole*, so
> `CheckoutService`, `OrderGroupingService`, `CheckoutServiceInterface`,
> `PaymentInitiatorInterface`, the `CheckoutData`/`CheckoutResult`/
> `PaymentInitiationResult` DTOs, `CheckoutValidationException`/
> `CheckoutPaymentException`, `CheckoutRequest` and the user-guard controller
> (now `User\CheckoutController`) all moved to `Modules\Invoice\App\…`. The
> endpoint is unchanged for clients — `POST /api/user/v1/checkout`, route name
> `user-api.checkout` — but it is registered in
> `Modules/Invoice/routes/api.php`; `Modules/Order/routes/user-api.php` is
> deleted and `Modules/Order` now owns only the post-checkout order lifecycle.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Invoice` |
| Status | Implemented |
| Priority | P1 — owns checkout and issues the invoice for every placement; legal/tax document layer |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` |
| Route files | `Modules/Invoice/routes/{admin-api,tenant-api,vendor-api,api}.php` (the user surface — including `POST /checkout` — lives in `api.php`) |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/vendor/v1/...`, `/api/user/v1/...` |

## 2. Responsibility

Invoice owns the **legal and tax document** produced from a commercial event —
the tenant-branded, sequentially-numbered, immutable record a buyer keeps and a
tax authority audits. It owns `Invoice`, `InvoiceItem`, `CreditNote`, the
per-tenant number sequences, the rendered PDF, and the tax snapshot as-charged.

It also owns **checkout orchestration** — the transaction that turns a validated
cart into one issued invoice plus its N vendor-split child orders, and then
initiates payment against that invoice (§8). Checkout lives here because its
unit of work *is* the invoice: the buyer commits to one document and one amount,
and the orders are the internal per-vendor decomposition of it.

It explicitly does **not** own:

- **Pricing or totals.** Totals are computed and frozen **onto the order rows**
  (`050`'s REQ-050-005) — by `CheckoutService`, which lives here but writes
  Order's snapshot. `InvoiceService` then *transcribes* those numbers (summed
  verbatim across the N child orders); it never recalculates them. This is the
  single most important boundary in this design — an invoice that computes its
  own totals is a second source of truth for money, and the two will drift.
  Owning checkout does not relax it: `issueForOrders()` reads only the persisted
  order rows.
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
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | Place a (possibly multi-vendor) checkout; view/download own invoices and credit notes; cancel one child order of an own invoice |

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

User\CheckoutController → CheckoutServiceInterface → CheckoutService
                                    ↘ OrderGroupingService (vendor split + total allocation)
                                    ↘ InvoiceServiceInterface::issueForOrders()
                                    ↘ PaymentInitiatorInterface (bound by Payment, post-commit)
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
| `InvoiceNumberingPolicy` | `invoice_numbering_policies` | ✅ FK → `tenants`, cascade | versioned reset requests with UTC effective date and requesting actor |
| `InvoiceSequenceAudit` | `invoice_sequence_audits` | ✅ FK → `tenants`, cascade | saved snapshot time and numbering policy, with scoped cohort and exception rows |

### `invoices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `invoice_number` | varchar(100) | **unique per tenant**, gapless within `(tenant_id, series, period)` |
| `series` | varchar(20) | default `standard`; `standard` / `credit_note` / `proforma` |
| `sequence_series` / `sequence_period` / `sequence_ordinal` / `sequence_policy_version` | tiny integer / char(6) / unsigned integer / unsigned integer | nullable on historical rows. New invoices and credit notes record the exact allocation and policy. |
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
| `period` | char(6) | `YYYYMM`, `YYYY00` for yearly, or `000000` for never-reset |
| `last_number` | unsigned integer | default `0` |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, series, period)`.

## 7. Enums & State Machines

| Enum | Backing | Values |
|---|---|---|
| `InvoiceStatus` | **int** | `1` draft, `2` issued, `3` paid, `4` partially_paid, `5` cancelled, `6` credited, `7` partially_credited. Exposes three guard sets: `cancellableValues(): [1, 2]`, `payableValues(): [1, 2, 4]` (draft / issued / partially_paid — the only statuses a payment may move to `paid`), `creditableValues(): [3, 4, 7]` (paid / partially_paid / partially_credited — the only statuses a credit note may credit from). |
| `InvoiceSeries` | string | `standard` (`INV`), `credit_note` (`CN`), `proforma` (`PF`, reserved — no endpoint) |
| `InvoiceNumberingReset` | int | `1` never (period `000000`), `2` yearly (`YYYY00`), `3` monthly (`YYYYMM`, the default) |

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
- **`cancelled` is terminal, and both inbound transitions now enforce that.**
  `MarkInvoicePaidOnPaymentSucceeded` only flips an invoice whose status is in
  `payableValues()`, and `CreditNoteService::transitionInvoiceStatus()` only
  credits from `creditableValues()`. Both previously wrote unconditionally, so a
  queued run landing after a cancellation could resurrect a `cancelled` invoice
  as `paid`/`credited` while its child orders stayed cancelled — a document
  claiming money was owed and collected on a purchase that no longer existed.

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
| `CheckoutServiceInterface` | `checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): CheckoutResult` | Places a checkout: one invoice + N vendor-split orders, then payment (below). Bound to `CheckoutService` in `InvoiceServiceProvider` |
| `PaymentInitiatorInterface` | `initiate(Invoice, ?string $provider): PaymentInitiationResult` | **Consumer-owned port defined here, bound by `Modules\Payment`** (`PaymentServiceProvider` → `PaymentService`). Resolving it when Payment is disabled throws `BindingResolutionException` — the deliberate degrade signal |

DTOs (`Modules\Invoice\App\DTOs\`): `CheckoutData`; `CheckoutResult` (readonly:
`Invoice $invoice`, `bool $created` — 201 vs 200, `?PaymentInitiationResult
$payment`, `bool $paymentUnavailable` — port unbound → controller 503);
`PaymentInitiationResult` (readonly: `status`, `?redirectUrl`,
`?gatewayReference`). Exceptions: `CheckoutValidationException`,
`CheckoutPaymentException`.

### `CheckoutService::checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): CheckoutResult`

Runs the placement atomically, then payment outside the transaction:

**Pre-flight (before the transaction):** load the buyer's active cart; missing cart →
`CheckoutValidationException` (`invoice::app.checkout.no-cart-found`); expired cart →
`CheckoutValidationException(['cart' => 'Cart has expired.'])`.

**Inside `DB::transaction`:**

1. **Idempotency replay** — `lockForUpdate()` lookup on `(tenant_id, user_id,
   idempotency_key)` against **`invoices`**; if found, return it immediately (`created`
   stays `false` — the controller answers **200** vs **201** for a fresh placement, and
   never re-initiates payment).
2. **Cart validation** — `CartServiceInterface::validate($cart)`; throws
   `CheckoutValidationException` with the cart's `issues` if not `ready`.
3. **Address validation** — `shipping_address` required (with required sub-fields);
   `billing_address` optional, falls back to shipping.
4. **Shipping cost** — the cart shipping estimator recalculates the selected method for the cart's weight, subtotal and destination. An unavailable selection returns 422. A calculator outage returns 503 before placement. A valid zero-priced quote is accepted. Clients may send `quoted_shipping_cost` to reject price changes for the same selected method. The cart-wide cost is allocated across vendor orders.
5. **Server-side cart-wide quote** — Cart and Invoice use the same quote service.
   Checkout evaluates the coupon against current cart items, currency, promotions, and
   the selected shipping rate before creating orders. It allocates merchandise savings
   to eligible lines, calculates tax on the adjusted basis, and keeps shipping savings
   and loyalty adjustments in separate amounts.
6. **Group by vendor** — `OrderGroupingService::groupByVendor()` partitions cart items by
   `variant.product.vendor_id` (vendor-less items form a `tenant` group);
   Each seller order carries the exact subtotal, merchandise discounts, and tax of
   its own items. Checkout allocates shipping and loyalty across groups with
   deterministic rounding so the child payables sum to the cart payable.
7. **Order numbers** — `generateOrderNumbers($tenantId, $count)` takes one
   `lockForUpdate()` on the **tenants row** (a serialization point that exists even for the
   first order of a month) plus one sargable `COUNT` on `(tenant_id, created_at)` for the
   current month, and hands out `sequence+1 … +N`. This is Order's
   `unique(tenant_id, order_number)` being protected — see [order.md](order.md) §11.
8. **Create one immutable snapshot per group** — `Order` (stamped with the group's
   `orders.vendor_id` since 2026-09-05 — `NULL` for the `tenant` group; this is what the
   vendor order surface scopes on) + per-line `OrderItem` (copies name/sku/price/image and
   freezes `vendor_id` at placement time, falling back to the order's `vendor_id` so it is
   always populated — AUTH-001, governs line-level redaction) + `OrderAddress` (billing + shipping,
   same payload for every group) + inventory reservation
   (`InventoryServiceInterface::reserve(variantId, qty, $order, tenantId)` per line).
   Tender columns start at `payable_total = grand_total`,
   `gift_card_total = wallet_total = 0`, `external_payment_due = grand_total`.
8b. **Attach tenders across ALL orders** — `attachTenders()` freezes the buyer's
   cart-level Wallet / GiftCard / Loyalty authorisations into **per-order legs**, each
   proportional to that order's payable remainder and capped at it, using the same
   exact-sum `allocateProportionally()` as the totals. Waterfall per order: gift cards
   reduce `payable_total` → Wallet reduces what is left → `external_payment_due` is what
   the gateway charges. Concretely:
   - **GiftCard** — capacity `min(Σ requested, Σ payable)` is split by payable share; each
     order calls GiftCard's existing per-order `reserve()` with its share and the cards'
     *remaining* requested amounts (no producer change). The order records what was
     actually reserved; a card that yields less (stale application) just leaves more in
     that order's `external_payment_due`, as on a single-order checkout.
   - **Loyalty** — the *value* was already split per group by `allocateGroupTotals()`
     (`loyalty_adjustment`); the *points* reservation follows it via
     `LoyaltyCheckoutInterface::attachOrders()`, which divides the cart reservation into
     per-order child reservations (largest-remainder points, FIFO-carved lot allocations,
     parent → terminal `SPLIT`).
   - **Wallet** — the cart hold is split by post-gift-card `external_payment_due` via
     `WalletCheckoutInterface::attachOrders()`, which creates one child hold + order tender
     row per order (parent hold → terminal `SPLIT`, `held_balance` untouched because the
     children sum to the parent). Legs that cannot sum to the hold (stale hold) raise the
     same `wallet-tender-mismatch` conflict as the single-order path.
   - **N = 1** takes the producers' original single-order `attachOrder()` paths, unchanged.

   Why it matters: every downstream per-order path — capture/consume on confirmation,
   release on cancel/fail, refund restoration, commission and settlement off
   `external_payment_due` — is now correct for **every** vendor's order. Previously all
   three tenders landed on the first group's order only, so a sibling order's refund could
   never restore store credit, and that first vendor's settlement basis was skewed low.
   (Closes the limitation deferred by spec 079 on 2026-09-04.)
9. **Issue the umbrella invoice** — `InvoiceServiceInterface::issueForOrders($orders,
    $userId, $idempotencyKey)` — one gapless invoice number, totals summed verbatim from
    the N orders, `orders.invoice_id` set on each and mirrored onto the in-memory models.
10. **Reserve coupon usage** — `CouponRedemptionServiceInterface::reserveForInvoice()`
    claims one use for the issued invoice and stores the evaluated savings and currency.
    Any refusal rolls back placement.
11. **Events + cart clear** — `OrderPlaced` (the event class is owned by
    [order.md](order.md)) is queued per order via `DB::afterCommit` so listeners see
    committed rows with `invoice_id` set; the cart is emptied inside the transaction
    (`clearAfterCheckout`) so a rollback restores it.

**After commit — payment:** `initiatePayment()` calls
`PaymentInitiatorInterface::initiate($invoice, $checkoutData['payment_method'] ?? null)`
strictly **after** the transaction commits, so the gateway HTTP call never runs under row
locks and can never roll the orders/invoice back.

- Port **unbound** → log + `CheckoutResult(paymentUnavailable: true)` → controller **503**
  with `errors.invoice_id`; the invoice + orders persist (`issued` / `pending`).
- Port **throws** (no gateway configured, unknown provider, …) →
  `CheckoutPaymentException($invoice, message)` → controller **422** with
  `errors.payment` + `errors.invoice_id`; the committed invoice + orders survive and the
  buyer retries via `POST /api/user/v1/orders/{order}/pay` (Payment module).
- **Success** → `CheckoutResult(payment: PaymentInitiationResult)` → **201**.
- A zero-`external_payment_due` invoice settles immediately through Payment's synthetic
  `system_credit` path (payment.md § Zero-Total Settlement).

Throws: `CheckoutValidationException` (422, nothing persisted),
`CheckoutPaymentException` (422, invoice + orders persisted),
`InsufficientStockException` (from Inventory — aborts transaction).

Checkout strings live under **`invoice::app.checkout.*`**: `success`,
`payment-unavailable`, `idempotency-key-required`, `validation-failed`,
`cart-empty`, `no-cart-found`, `shipping-address-required`,
`billing-address-required`. (They were removed from `order::app`, which no
longer carries `orders.checkout-success` / `orders.payment-unavailable` or any
`checkout.*` group.)

### Gapless numbering under concurrency

Naïve approaches all fail: `COUNT(*) + 1` races, `MAX(number) + 1` races, and
an auto-increment id produces gaps on rollback. The workable pattern (prior art:
Edge's `InvoiceNumberGenerator`) is a **dedicated sequence table with a row
lock**:

1. `SELECT ... FOR UPDATE` the `(tenant_id, series, period)` row (created on
   demand; a duplicate-key race on first insert falls back to a locked re-select).
2. Increment `last_number` and read it back.
3. Format `"{PREFIX}-{period}-{6-digit number}"`, e.g. `INV-202609-000001`.

Issuance locks the tenant before reserving a number. The counter and document insert share the transaction for both checkout and direct issuance. A failed transaction rolls back the number and the document together. New invoices and credit notes carry the exact series, period, ordinal and numbering policy version used at issue.

Reset requests record a version and prospective UTC effective date. The invoice settings response distinguishes the requested reset and the active policy. Issued numbers, legal issuer snapshots, tax allocations and stored files retain their original records.

The tenant audit runs daily at 02:30 UTC on the maintenance queue. It records a snapshot time and reports missing ordinals and counters, orphaned counters, duplicates, out-of-range ordinals and unclassifiable documents. It includes cancelled numbered invoices. It uses structured metadata where available and parses historical numbers only when the series, period and ordinal are unambiguous. Each scan keeps a consistent view using the same tenant lock as issuance and reads the sources in bounded batches. The audit leaves document fields and stored PDF bytes intact.

The live buyer view and newly generated invoice PDFs show the recorded state, such as **Unpaid invoice**, **Partially paid invoice** or **Paid invoice**. The display can recognize a recorded invoice payment while the queued invoice update is pending. The title and original number identify the same document. The numbering policy determines the sequence and the issuer snapshot identifies the issuer recorded at issuance.

## 9. ACL Permissions

| File | Keys |
|---|---|
| `Modules/Invoice/config/acl.php` | `invoices.show`, `invoices.export` |
| `Modules/Invoice/config/tenant_acl.php` | `invoices.show`, `invoices.issue` *(defined, no endpoint yet)*, `invoices.cancel`, `invoices.export`, `credit-notes.show`, `invoice-settings.manage`, `invoice-sequences.show` |
| `Modules/Invoice/config/vendor_acl.php` | `invoices.show` (own lines only) |

The user surface — including `POST /checkout` — carries **no permission keys**:
it is `auth:user-api` plus per-row ownership (`invoice.user_id === auth()->id()`),
same as before the move.

## 10. API Endpoints

> Live. Full contracts (permissions, error shapes) in
> [`specs/078-invoice-module/contracts/endpoints.md`](../../specs/078-invoice-module/contracts/endpoints.md).

### Admin — `/api/admin/v1/` (guard `admin-api`)
`GET /invoices`, `GET /invoices/{invoice}` (cross-tenant, read-only),
`GET /invoice-sequences/integrity`, `GET /invoice-sequences/exceptions`, and `GET /invoice-sequences/documents/{documentType}/{document}` read the saved audit under `invoices.export`. Admin lists accept the optional `tenant_id` filter.

### Tenant — `/api/tenant/v1/` (guard `tenant-api`)
`GET /invoices`, `GET /invoices/{invoice}`, `POST /invoices/{invoice}/cancel`,
`GET /invoices/{invoice}/pdf`, `GET /invoices/export`,
`GET /credit-notes`, `GET /credit-notes/{creditNote}`, `GET /credit-notes/{creditNote}/pdf`,
`GET|PUT /invoice-settings`. The Tenant audit uses the same three invoice-sequence paths under `invoice-sequences.show` and resolves the workspace from the session.

### Vendor — `/api/vendor/v1/` (guard `vendor-api`)
`GET /invoices` — own lines only (dual-scoped by denormalized `invoice_items.vendor_id`
+ resolved tenant), buyer PII redacted to name + address, no totals.

### User — `/api/user/v1/` (guard `user-api`)
`POST /checkout` — route name `user-api.checkout`, handled by
`User\CheckoutController`. **Requires an `Idempotency-Key` header** (422
`errors.idempotency_key` if missing). `201` fresh / `200` replay; response
`data = {invoice: InvoiceResource, payment: {status, redirect_url,
gateway_reference}|null}`. Request body (`CheckoutRequest`):
`shipping_method_id` (required integer), `payment_method` (nullable string ≤ 50 —
gateway provider key, e.g. `cod`), `shipping_address` (required array:
`first_name`, `last_name`, `address_line_1`, `city`, `country` required; `phone`,
`address_line_2`, `state`, `postal_code` optional), `billing_address` (optional,
same shape). Totals are never accepted from the client. The path and name are
unchanged from when this endpoint lived in `Modules/Order`.

`GET /invoices` *(eager-loads `orders`, so each row carries its child orders' ids
and statuses — see §11)*, `GET /invoices/{invoice}` *(079: the buyer's only
order-level detail view, nests the per-vendor order breakdown)*,
`GET /invoices/{invoice}/pdf`, `GET /credit-notes`,
`POST /invoices/{invoice}/orders/{order}/cancel` *(079: cancels one
child order without affecting siblings; delegates to
`OrderServiceInterface::updateStatus()` cross-module. This is the buyer's
only order-level write now that `Modules/Order`'s buyer routes are gone)*.

The buyer invoice list accepts `search` (invoice number, child order number, or seller name), exact `order_reference` or `order_id`, and `order_state` (`open`, `delivered`, `cancelled`, or `returnable`). Buyer and resolved store scope apply before filtering. Results sort by issued time and id. `returnable` narrows the return picker to delivery candidates, then the Return module evaluates eligibility for the chosen order.

PDF endpoints return `200` with the file when it is available. A buyer request for an owned invoice with a missing file queues a tenant-scoped render and returns `202` with `data.status = "pending"`. Retry the download after the queue finishes.

## 11. Business Rules

- **Totals are transcribed, never recomputed.** An issued invoice's totals equal
  the **sum of its child orders'** frozen totals exactly (bcmath additions of
  already-frozen figures). Any discrepancy is a bug, and is worth an explicit
  test.
- **Issued at checkout, before payment.** The document exists the moment the
  orders do — with `status = issued`, not `paid`. Payment only moves it to
  `paid` (`MarkInvoicePaidOnPaymentSucceeded`, idempotent, row-locked; never
  touches `orders.status`), **and only from a status in
  `InvoiceStatus::payableValues()`** — a cancelled or already-credited invoice is
  left alone rather than resurrected by a late queued run.
- **Crediting is likewise status-guarded.**
  `CreditNoteService::transitionInvoiceStatus()` re-reads the invoice **under a
  row lock** and only writes when its status is in
  `InvoiceStatus::creditableValues()`; anything else is logged and no-ops. You
  cannot credit money back off a document that never collected it.
- **Checkout is idempotent per `(tenant, buyer, key)`.** The
  `Idempotency-Key` header is mandatory on `POST /checkout`; a replay returns the
  original invoice with HTTP 200 and never re-touches the gateway. The unique
  constraint `invoices (tenant_id, user_id, idempotency_key)` is what makes this
  safe under concurrent retries, and it is the reason checkout dedup lives on the
  invoice rather than on `orders.idempotency_key`.
- **Atomic placement, durable invoice.** Orders + items + addresses +
  reservations + invoice + cart clear are one `DB::transaction`; payment
  initiation happens **after** commit and can never roll placement back.
- **The buyer's invoice list is their order index.** `listForUser()` eager-loads
  `orders`, so every row exposes its child orders' ids and statuses. The buyer has
  no Order surface at all, and those ids are exactly what the order-scoped buyer
  actions on other modules key off — `POST /invoices/{invoice}/orders/{order}/cancel`
  here, OrderReturn's `orders/{order}/returns`, Shipping's tracking. Omitting the
  relation leaves a list the buyer cannot act on.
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
- **Coupon usage follows paid beneficiaries.** A new reservation is confirmed once
  a child with frozen coupon savings is paid. If all beneficiaries cancelled unpaid,
  an unrelated child's payment on the settled invoice releases the pending use.
  A cancelled invoice also releases pending usage once unresolved payment attempts
  clear. A maintenance job reconciles pending claims every five minutes.
  Older order-anchored claims keep their existing settlement rules. Refunds preserve
  confirmed usage.
- **One credit note per settled refund**, carrying that refund's per-line
  `amount` + `tax_amount` split verbatim; the invoice flips to
  `partially_credited`/`credited` accordingly.
- Money columns are `DECIMAL(12,2)` with `bcmath`, matching Order/Payment/Refund.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `InvoiceIssued` (`$invoice`) | after `issueForOrders` commits | — |
| Event | `CreditNoteIssued` | after a credit note is issued | — |
| Listener | `MarkInvoicePaidOnPaymentSucceeded` | `PaymentSucceeded` (invoice-level payments only); transitions to `paid` **only from `InvoiceStatus::payableValues()`** | `default`, queued, afterCommit |
| Listener | `CancelInvoiceWhenAllOrdersCancelled` | `OrderCancelled` (auto-cancel when no live sibling remains) | `default`, queued, afterCommit, tries 3 |
| Listener | `IssueCreditNoteOnRefundSettled` | `RefundSucceeded` | `default`, queued, afterCommit, tries 3 |
| Job | `RenderInvoicePdfJob` | `InvoiceService::render()` | `default`, tries 3 |
| Job | `RenderCreditNotePdfJob` | credit-note issue | `default`, tries 3 |
| Job | `ExportInvoicesJob` | tenant export endpoint | `exports` (streamed CSV with CSV-injection guard) |
| Notification | `InvoiceAvailableNotification` | after an invoice PDF renders | `default` (mail + database) |

PDF rendering uses `barryvdh/laravel-dompdf` with a graceful-degradation guard:
if the package is absent the jobs log a warning and skip instead of failing.

The buyer PDF endpoint dispatches the render on demand. Repeated requests share
one queued job per tenant and invoice while the job is pending. Credit-note PDFs
are queued after issuance commits. Both rendering jobs initialize the owning
tenant before accessing the document, and they reuse its issued number on retry.

## 13. Dependencies

- **Requires:** `Order` (050 — Invoice *creates* the child orders at checkout and
  transcribes their totals at issue time; Order holds the `invoice_id` FK back,
  so the relationship is bidirectional, but Order no longer calls Invoice for
  checkout), `Payment` (051, `PaymentInitiatorInterface` binding + event + FKs),
  `Refund` (052, credit-note trigger), `Currency` (056, FK), `Tenant`, `User`,
  `Core`.
- **Required by checkout specifically** (all called from `CheckoutService`, all
  degrading individually when unbound except `Cart`): `Cart` (validate + clear),
  `Inventory` (reserve), `Coupon` (redeem), `Shipping` (rate lookup, degrades to
  `0.00`), `GiftCard` / `Loyalty` / `Wallet` (tender reserve/attach), `Product`
  (variant snapshots + the `vendor_id` frozen onto each order line). This is the
  dependency set that moved here from `Modules/Order` along with checkout.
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

Pinned by `Modules/Invoice/Tests/Feature/`:

- `CheckoutServiceTest` — tender allocation across vendor orders: a Wallet hold is
  split by payable remainder with exact sum (full and partial holds), gift cards are
  reserved per order from the cards' remaining amounts, the loyalty points split follows
  the loyalty value split, the gift-card→wallet waterfall leaves each order with its true
  `external_payment_due`, and a single-vendor checkout still uses `attachOrder()`;
  happy path creates N per-vendor orders under one
  invoice with immutable snapshots, consecutive order numbers, and exact
  allocation (`SUM(grand_total)` = cart total); per-unit cart tax × quantity
  reproduced on the order; exact coupon allocation by eligibility; idempotency
  replay returns the same invoice (`created=false`, gateway hit exactly once);
  insufficient stock aborts with zero orders/items/invoices and an untouched
  cart; expired and empty carts reject; totals immutable after creation; cart
  fully cleared after checkout; payment port unbound → `paymentUnavailable=true`
  with invoice/orders persisted (and a replay returns the original invoice);
  `payment_method` passed through to `initiate(Invoice, 'cod')`; a gateway throw
  after commit raises `CheckoutPaymentException` carrying the committed invoice;
  one coupon reservation per invoice; a refused coupon aborts
  with `reason_code` and full rollback including cart lines.
- `CheckoutAtomicityTest` / `MultiVendorCheckoutSplitsOrdersTest` — placement is
  all-or-nothing, and a multi-vendor cart splits into one order per vendor group
  under a single invoice. Both share
  `Tests/Feature/Concerns/BuildsMultiVendorCheckoutFixtures`.
- `CheckoutControllerTest` — the HTTP contract (split out of Order's
  `OrderControllerTest`): missing `Idempotency-Key` → 422 `errors.idempotency_key`;
  `payment_method` > 50 chars → 422; fresh checkout → 201 with `data.invoice` +
  `data.payment`, replay → 200 same invoice id without re-calling the gateway;
  503 with `errors.invoice_id` when the port is unbound (invoice + order persist);
  422 with `errors.invoice_id` when initiation throws; expired cart → 422 with no
  invoice persisted.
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
- `MarkInvoicePaidOnPaymentSucceededTest` — a payable invoice moves to `paid`,
  and an invoice outside `payableValues()` (notably `cancelled`) is left
  untouched by a late-arriving `PaymentSucceeded`.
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

- Modules: [order.md](order.md) *(post-checkout order lifecycle)*,
  [cart.md](cart.md), [payment.md](payment.md),
  [refund.md](refund.md), [tax.md](tax.md), [currency.md](currency.md),
  [settlement-payout.md](settlement-payout.md)
- Workflow: [workflows/order-checkout.md](../workflows/order-checkout.md)
- Planning: [planning/06-cart-checkout-order.md](../planning/06-cart-checkout-order.md),
  [planning/15-tax-strategy.md](../planning/15-tax-strategy.md)
- Spec-kit: [`specs/078-invoice-module/spec.md`](../../specs/078-invoice-module/spec.md),
  [plan.md](../../specs/078-invoice-module/plan.md),
  [data-model.md](../../specs/078-invoice-module/data-model.md),
  [contracts/endpoints.md](../../specs/078-invoice-module/contracts/endpoints.md),
  [tasks.md](../../specs/078-invoice-module/tasks.md);
  `specs/079-multi-vendor-checkout/` for the checkout-time issuance redesign


## Versioned frozen paid-item basis (18 November 2026)

New Checkout-created orders declare `pricing_snapshot_version=2`. Persisted cart/order `line_total` is post-line-discount/pre-tax; it must not be mistaken for tax-inclusive money paid. Order's `PaidOrderItemBasisInterface` validates frozen header/item totals, allocates coupon/loyalty cents, separates paid shipping and loyalty funding, and reports actual merchandise money/tender-paid basis. Wallet and gift cards are payment tenders, not discounts. Refund and Loyalty consumers use this owned port rather than duplicating price formulas. Null/1 legacy orders keep the explicit legacy compatibility contract; no historical snapshots are fabricated or backfilled. See [paid-item basis and refund rules](../planning/27-paid-item-basis.md).

## Optional shopping funnel producer — development checkpoint, 19 November 2026

The [retained shopping funnel](../planning/33-retained-shopping-funnel.md) distinguishes
checkout submission, committed invoice placement and later qualifying funding.
`CheckoutService` records an admitted, owner-matched request against a lightweight
Cart-owned snapshot before its placement transaction. A failed business attempt
may retain that submitted stage; it cannot create a placement fact.

Placement attaches one immutable invoice receipt and its actual frozen child-order
seller groups inside the successful financial transaction, before clearing the cart.
An inventory/tender/invoice rollback removes that placement receipt too. Idempotency
replay returns the existing invoice without manufacturing another submission or
placement. A gateway initialization error after commit does not erase placement;
unpaid COD is still not a funded conversion. Reports derives funding independently
from Payment's retained proof, subject to the optional collection end and cutoff.

Ordinary measurement errors are isolated with savepoints and disable optional
measurement for the request. A deadlock that aborts the native parent transaction
must reach the bounded whole-checkout retry; continuing as if that parent could commit
would be unsafe. No provider activation or live measurement rollout is implied.
