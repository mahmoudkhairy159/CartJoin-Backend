# Multi-Vendor Checkout: Invoice-Umbrella Order Splitting

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Cross-cutting (spans Phase 4 Cart/Checkout, Phase 6 Order, Phase 7 Payment, Phase 8 Finance/Invoice) per `documentation/ecommerce-roadmap.md`
> **Feature ID**: 079
> **Module**: `Modules/Order`, `Modules/Invoice`, `Modules/Payment`, `Modules/Cart`, `Modules/Refund`, `Modules/Inventory`, `Modules/Shipping` (cross-module)

## Overview

Today, one checkout produces exactly one `Order` regardless of how many
vendors' products are in the cart, and `Invoice` is issued **after** payment
as a document that transcribes that one order's totals. This feature
inverts that relationship for multi-vendor carts: checkout groups cart lines
by `vendor_id` and creates **one `Order` per vendor**, all created together
under a **single umbrella `Invoice`** at checkout time (before payment). The
buyer pays and tracks **one Invoice**; each vendor sees and fulfills only
**their own Order**. This mirrors the pattern found in the Edge platform's
`OrderService::createOrderFromProductsArray()` + `InvoiceService::
createInvoiceForOrders()` (prior art, adapted — Edge wires this only into a
secondary booking-addon path, not its primary checkout).

## Problem / Current State

`Modules/Order`, `Modules/Payment`, and `Modules/Invoice` are all implemented
and shipping today, built around a **1 checkout : 1 Order : 1 Invoice**
assumption:

- `CheckoutService::checkout()` creates exactly one `Order` (with one
  `grand_total`) regardless of how many vendors are represented in the
  cart's line items; vendor ownership is tracked only at the
  `order_items.vendor_id` line level.
- `Modules/Payment` charges and reconciles against a single `orders.id`
  (`payments.order_id`).
- `Modules/Invoice` (078-invoice-module, implemented 2026-09-03) auto-issues
  exactly one `Invoice` per `Order` after `PaymentSucceeded`, with
  `invoices.invoiceable_type/id` pointing at that one order.
- `Modules/Refund` already compensates for the single-order-multi-vendor
  gap at settlement time: `RefundService::initiate()` splits a refund
  request into **one `Refund` row per vendor** represented in the requested
  lines — evidence that vendor-level separation is already a real
  operational need, currently solved downstream of Order instead of at
  checkout.

Without this feature, a buyer with a 3-vendor cart gets one order, one
invoice, and vendors can only be shown their own **lines** of that shared
order/invoice (already built via `Modules/Invoice`'s vendor-scoped resource
redaction) rather than an object they can independently manage the
lifecycle of (status transitions, shipment, cancellation) without touching
another vendor's items.

## Outcome

- A cart containing products from N distinct vendors, at checkout,
  produces **N `Order` rows** (one per vendor) and **exactly one `Invoice`**
  that is the parent of all N orders.
- The buyer's invoice view lists one payable total and one payment; drilling
  in shows the per-vendor order breakdown only as invoice line detail, not
  as N separate "your orders" list entries.
- Each vendor's dashboard shows only their own `Order` — its own status
  lifecycle, its own shipment, its own line items — with no visibility into
  sibling vendors' orders on the same invoice.
- A single-vendor cart (today's common case) still produces exactly one
  `Order` and one `Invoice` — this is the N=1 case of the same model, not a
  separate code path.
- Refund, Commission, and SettlementPayout continue to operate per-`Order`
  (i.e., inherently per-vendor now, since an Order can never span vendors
  under this model) — `Refund`'s existing "one leg per vendor" splitting
  logic becomes unnecessary for new orders (each refund request against a
  single-vendor Order is already vendor-scoped) but must not break for
  historical multi-vendor orders that predate this feature.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer (buyer) | `user-api` | Views/pays own Invoice; sees a read-only, per-vendor order breakdown within that invoice's detail view | Own invoices/orders only |
| Tenant Admin | `tenant-api` | Views invoices and their constituent orders; manages order fulfillment status per order, same as today | Own tenant |
| Vendor Admin | `vendor-api` | Views/manages only their own `Order`(s); no visibility into sibling vendors' orders on a shared invoice, and no direct invoice/payment access beyond what `Modules/Invoice`'s existing vendor surface already exposes (redacted line view) | Own vendor + active tenant workspace, dual-scoped |
| Platform Admin | `admin-api` | Read-only cross-tenant oversight of invoices and their orders | Cross-tenant |

## User Stories

- As a **customer**, I want to check out a cart with items from multiple
  vendors and receive **one invoice and one payment**, so that I don't have
  to pay separately per vendor.
- As a **customer**, I want my order history to be organized around what I
  bought (invoices), not around which vendor fulfilled which part, so that
  I have one coherent purchase record per checkout.
- As a **vendor admin**, I want to see and manage only the order containing
  my own products, so that I never see another vendor's items, buyer
  payment details, or fulfillment status.
- As a **tenant admin**, I want to see both the umbrella invoice and each
  vendor's order status, so that I can track fulfillment across vendors for
  a single customer purchase.
- As a **platform admin**, I want cross-tenant read visibility into
  invoices and their child orders, so that I can audit multi-vendor
  purchases the same way I audit single-vendor ones today.

## Functional Requirements

### Checkout splitting

**REQ-079-001**: Checkout groups the validated cart's line items by
`vendor_id` (products without a vendor — tenant-owned/first-party catalog —
form their own group under a null/tenant vendor key) before creating any
`Order` row.
- Acceptance: A cart with items from 2 vendors and 1 tenant-owned product
  produces exactly 3 `Order` rows after checkout.

**REQ-079-002**: All `Order` rows produced by one checkout are created
atomically with their parent `Invoice`, in the same database transaction
that today creates the single `Order` — if any part fails, none of the
orders or the invoice are created.
- Acceptance: A simulated failure partway through multi-order creation
  leaves zero orders and zero invoices for that checkout attempt.

**REQ-079-003**: Each vendor-group `Order`'s totals (subtotal, tax,
shipping, grand total) are computed independently from only that vendor's
line items — never as a proportional split of a combined total.
- Acceptance: Sum of all child orders' `grand_total` for one checkout
  equals the parent invoice's `grand_total` exactly.

**REQ-079-004**: The parent `Invoice` is created in the same checkout
transaction, before payment is initiated, with a status representing
"awaiting payment" rather than the current post-payment "paid" issuance.
- Acceptance: Immediately after a successful checkout API call (before any
  payment webhook fires), `GET` the invoice and see it exists with all N
  child orders attached and status = pending/awaiting-payment.

**REQ-079-005**: `Invoice` totals (subtotal, discount, tax, shipping, grand
total) are the exact sum of its child orders' corresponding totals — Invoice
never independently computes or rounds a total that could drift from the
sum of its children.
- Acceptance: For any invoice, `invoice.grand_total == SUM(child_orders.grand_total)` to the cent, verified as an automated invariant test.

### Payment

**REQ-079-006**: A single payment charges the whole invoice's grand total
in one gateway transaction (or one COD collection) — the buyer is never
shown or charged N separate payment prompts for one checkout.
- Acceptance: A 3-vendor checkout results in exactly one `Payment` row (or
  one gateway payment intent) for the full invoice amount.

**REQ-079-007**: When the invoice-level payment succeeds, every child order
transitions to paid together, atomically — there is no state where the
invoice is paid but a child order is still awaiting payment, or vice versa.
- Acceptance: Immediately after payment-succeeded processing, all N child
  orders show `payment_status = paid` and the invoice shows `status = paid`.

### Buyer, vendor, and admin visibility

**REQ-079-008**: The buyer (`user-api`) has no direct Order access at all —
`Modules/Order`'s existing `GET /api/user/v1/orders` and
`GET /api/user/v1/orders/{id}` routes/controller are removed. The buyer's
only purchase surface is `Modules/Invoice`'s user endpoints
(`GET /invoices`, `GET /invoices/{id}`, `GET /invoices/{id}/pdf`); the
per-vendor order breakdown is nested, read-only detail inside the invoice
response, never a separately callable order resource.
- Acceptance: `GET /api/user/v1/orders` no longer exists (404/no route);
  `GET /api/user/v1/invoices/{id}` returns the per-vendor order lines
  nested in its response.

**REQ-079-009**: A vendor admin's `Order` surface (`vendor-api`) shows only
orders where every line belongs to that vendor — by construction, this is
every order created under this feature (single-vendor by design) plus any
already-vendor-scoped historical order. A vendor never sees another
vendor's sibling order on the same invoice, its buyer PII, or its payment
detail.
- Acceptance: A vendor admin querying orders for an invoice they share with
  another vendor sees only their own one order; the sibling vendor's order
  ID returns 404.

**REQ-079-010**: Tenant admin and platform admin surfaces can navigate from
an invoice to its full set of child orders (all vendors) and from any order
back to its parent invoice.
- Acceptance: Tenant admin's order detail response includes the parent
  `invoice_number`; invoice detail response includes all child
  `order_number`s with their per-vendor totals.

### Refund / Commission / SettlementPayout continuity

**REQ-079-011**: Refund, Commission, and SettlementPayout continue to
operate against `Order` exactly as they do today — no schema or service
contract change to those modules is required by this feature, because an
`Order` is now guaranteed single-vendor.
- Acceptance: Existing Refund/Commission/SettlementPayout feature tests
  continue to pass unmodified against orders created under this feature.

**REQ-079-012**: A partial cancellation or refund of one vendor's order
within a multi-order invoice does not affect sibling orders' state, and
produces a credit note against the shared invoice for only that order's
portion, using the existing one-credit-note-per-settled-refund mechanism.
- Acceptance: Cancelling/refunding one of three orders on an invoice leaves
  the other two orders and their portion of the invoice untouched, and
  produces exactly one credit note for the refunded order's amount.

## Success Criteria

- A multi-vendor checkout that today produces 1 order/1 invoice instead
  produces N orders (one per vendor)/1 invoice, with zero change to total
  amount charged to the buyer.
- Buyers report (via support-ticket volume or equivalent existing metric)
  no increase in "why do I have multiple orders for one purchase"
  confusion — the invoice, not the order, is the buyer-facing unit of a
  purchase.
- Vendors can filter their fulfillment queue to "my orders" with zero
  cross-vendor leakage, verified by the existing vendor dual-scoping test
  pattern (`404`, never partial data, never PII).
- All existing single-vendor checkout, payment, refund, commission, and
  settlement flows continue to pass their current test suites unmodified.

## Tenant Isolation Rules

- `Invoice` and every child `Order` it produces carry the same `tenant_id`,
  resolved from context, never the request body — unchanged from today's
  rule for both modules.
- Cross-tenant access to an invoice or any of its child orders returns 404,
  not 403 — unchanged.
- A vendor's dual-scoping (`vendor_id` + active tenant + `approved`
  `tenant_vendors` link) applies to each child `Order` individually; there
  is no vendor scope check at the Invoice level beyond the existing
  redacted line-item view `Modules/Invoice` already exposes.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Invoice` | Umbrella purchase document; now created **at checkout** (pre-payment) rather than post-payment; parent of 1..N `Order` rows for one checkout | Yes |
| `Order` | Per-vendor fulfillment unit; every `Order` created under this feature belongs to exactly one vendor (or the tenant's own first-party catalog) and to exactly one parent `Invoice` | Yes |
| `Order.invoice_id` *(new)* | FK linking an order to its parent invoice; nullable only for historical pre-feature orders that predate this column | Yes (via order) |
| `Order.vendor_id` *(amendment 2026-09-05)* | Nullable FK → `vendors` (`nullOnDelete`, index `(tenant_id, vendor_id)`) stamped from the vendor group at checkout; `NULL` = tenant/platform-owned products. Vendor-surface scoping and the Admin/Tenant `vendor_id` list filter read this column rather than deriving ownership through `order_items` / `products`. See `data-model.md` amendment. | Yes (via order) |
| `Payment` | One payment row per invoice (not per order) under this feature | Yes |
| `CreditNote` | Unchanged — still one per settled refund, still references the shared parent `Invoice` | Yes |

## Reference Modules

> Modules whose patterns this feature should mirror. Read their code before planning.

- `Modules/Invoice` (078) — gapless numbering, immutability rules, PDF
  rendering, vendor redaction pattern all carry forward unchanged; only the
  issuance **trigger** (checkout vs. payment-capture) and **parent**
  (invoiceable becomes 1:N orders instead of 1:1) change.
- `Modules/Refund` (052) — its existing per-vendor refund-leg splitting
  logic is the closest existing precedent for "one financial event, split
  by vendor" and should inform how partial-order cancellation within a
  shared invoice is designed.
- Edge platform prior art (external, read-only reference — not in this
  repo's `Modules/`): `OrderService::createOrderFromProductsArray()`
  (vendor+date grouping into multiple orders) and
  `InvoiceService::createInvoiceForOrders()` (umbrella invoice aggregating
  multiple orders' items via a join). Adapt the pattern; do not port the
  code verbatim — Edge's domain (space/booking rental) and schema differ
  materially from this project's e-commerce cart/checkout.

## Documentation Sources

> Read these before `/speckit.plan`. Constitution wins on engineering rules.

- `documentation/modules/order.md`, `documentation/modules/invoice.md`,
  `documentation/modules/payment.md`, `documentation/modules/refund.md`
- `documentation/business-rules.md` (checkout, order, payment sections)
- `documentation/workflows/order-checkout.md`,
  `documentation/workflows/payment-flow.md`
- `documentation/dependency-map.md` (this feature changes the Invoice ↔
  Order dependency direction — the map must be updated as part of planning)
- `specs/078-invoice-module/` (spec, data-model, contracts — the module
  this feature restructures)

## Edge Cases

- **Single-vendor cart**: produces exactly 1 order + 1 invoice — must be
  indistinguishable in shape from today's output (no consumer of the API
  should need to special-case N=1 vs N>1).
- **Cart with only tenant-owned (no-vendor) products**: forms its own
  single order under a null-vendor group; still gets its own invoice.
- **Vendor becomes unapproved between cart-add and checkout**: existing
  cart validation already rejects this before order creation — no new
  behavior needed, but the grouping step must run after that validation,
  not before.
- **Inventory reservation failure for one vendor's items mid-checkout**:
  the whole checkout transaction rolls back (REQ-079-002) — no partial
  invoice with only some vendors' orders.
- **Historical orders/invoices predating this feature**: not a concern —
  per Clarifications below, this project has no production data yet; the
  schema is adjusted directly in the existing `078-invoice-module`/Order
  migration files (not a new additive migration) and the database is reset
  fresh rather than backfilled.

## Assumptions

- Vendor grouping key is `vendor_id` alone (no secondary grouping by
  fulfillment date/location — this project's `Product`/`OrderItem` schema
  has no such secondary dimension today, unlike Edge's booking-date
  grouping).
- Invoice's existing `series`/gapless-numbering machinery
  (`InvoiceNumberGenerator`) is reused unchanged; only the trigger moves
  earlier (checkout time instead of payment-capture time).
- The existing `invoices.invoiceable_type`/`invoiceable_id` polymorphic
  columns are retained in the (edited-in-place) `create_invoices_table`
  migration for forward compatibility (e.g. a future Subscription
  invoiceable), but are no longer the mechanism linking an Invoice to its
  Orders — that becomes `orders.invoice_id`, a plain one-to-many FK, added
  directly to the existing `create_orders_table` migration since this
  project has no production data yet (per Clarifications: edit migrations
  in place, reset the database, no backfill migration needed).
- `Modules/Invoice`'s `IssueInvoiceOnOrderPaid` listener (bound to
  `PaymentSucceeded`) is removed/replaced — issuance moves to checkout
  time, so there is no longer a "listen for payment, then issue" step for
  the Order invoiceable case. `InvoiceService::issueForOrder()` is replaced
  by an invoice-creation step inside `CheckoutService`.
- Refund's existing "one refund leg per vendor" splitting logic is left
  in place (not removed) for backward compatibility with historical
  multi-vendor orders, but becomes effectively a no-op single-leg path for
  any order created after this feature ships (since such an order can only
  ever contain one vendor's lines).

## Dependencies

- **Requires**: `Modules/Order` (050), `Modules/Payment` (051),
  `Modules/Refund` (052), `Modules/Invoice` (078) — all already implemented
  and are the modules this feature restructures.
- **Enables**: Cleaner per-vendor SettlementPayout reconciliation (no
  longer needs to reason about multi-vendor orders at all for new data);
  a future vendor-facing "my orders" dashboard with zero redaction logic
  needed (today's line-level redaction in `Modules/Invoice`'s vendor
  surface remains for the invoice view, but the Order surface needs none).

## Out of Scope

- Per-vendor shipping cost/tax recalculation logic changes — this feature
  changes *where* totals are computed (per vendor-order instead of per
  cart) but not *how* shipping/tax are calculated; that logic is reused
  unchanged, just invoked once per vendor group instead of once per cart.
- Partial-invoice payment (buyer paying some vendors' orders now, others
  later) — one invoice is paid in full, in one transaction, or not at all.
- Vendor-initiated order splitting/merging after checkout — the split
  happens once, at checkout, and is not editable afterward.
- Changes to how `Cart` itself stores or displays line items — the cart
  remains a single unified list; grouping happens only at the checkout
  boundary.

## Clarifications

> Populated by `/speckit.clarify`. Do not plan until ambiguities here are resolved.

### Session 2026-09-04

- **Q: Should historical orders/invoices be backfilled into the new
  Invoice-has-many-Orders shape, or left on the old 1:1 relationship?**
  **A: Neither — the app has no production data yet.** Edit the existing
  `Modules/Order`/`Modules/Invoice` migration files in place to add the new
  shape (`orders.invoice_id`, invoice-created-at-checkout status flow), then
  reset the database (`module:migrate-fresh-ordered`). No backfill
  migration, no dual-shape compatibility code.
- **Q: Should the buyer-facing `GET /api/user/v1/orders` endpoint be
  removed or kept as a secondary/legacy view?**
  **A: Removed.** The buyer has no direct Order access at all — Invoice is
  the sole purchase surface for the `user-api` guard. See REQ-079-008.
- **Q: Should payment target the Invoice or continue targeting individual
  Orders?**
  **A: Invoice.** One payment charges the whole invoice; all child orders
  move to paid together (REQ-079-006, REQ-079-007) — this was already the
  clear intent of the original feature request ("one invoice... one
  payment") and did not need a separate round-trip to confirm.

## Post-review amendments (2026-09-04)

Closed by commit `6cc15876` (code) and `70b83f0e` (documentation) after the
implementation review of the checkout → invoice → payment → refund → reporting
flow. Each item below was a gap between this spec's requirements (or the
platform business rules) and the shipped code; the code is now the source of
truth and `documentation/modules/{order,invoice,payment,refund,cart,reports}.md`
describe the resulting behaviour.

1. **REQ-079-007 satisfied via `OrderService::confirmOrder()` per child order.**
   The invoice-level `PaymentSucceeded` listener no longer mirrors
   `payment_status` alone — it runs `confirmOrder()` for every
   `Payment::affectedOrders()`, so inventory reservations are confirmed,
   Wallet/GiftCard/Loyalty tenders captured, coupon redemptions confirmed and
   commission ledger rows written for each vendor order.
2. **Invoice-level `PaymentFailed` path.** The failure listener runs
   `OrderService::failOrder()` on every affected child order (reservations,
   tenders and coupon slots released; `payment_status = failed`).
3. **Refund payment resolution via the invoice + per-order headroom cap.**
   `RefundService` matches `payments.order_id = order.id OR
   (order.invoice_id IS NOT NULL AND payments.invoice_id = order.invoice_id)`,
   and caps every refund at the order's own `grand_total − reservedForOrder`
   on top of the shared payment headroom; a shared payment reports `refunded`
   only once all siblings are fully refunded.
4. **Idempotency scoped by user.** The unique key on `invoices` is now
   `(tenant_id, user_id, idempotency_key)`; a second buyer reusing another
   buyer's key gets their own invoice, never a replay of the first buyer's.
5. **Cart cleared after checkout.** `CartServiceInterface::clearAfterCheckout()`
   empties the cart inside the placement transaction (a rollback restores it);
   an expired cart is rejected with 422 before any work happens.
6. **Coupon redemption lifecycle.** Redeemed once at checkout (first order),
   confirmed by `confirmOrder()` on payment success, released on payment
   failure and on cancellation (`releaseCouponRedemptions`, idempotent).
7. **Per-unit tax fix.** Cart-wide totals multiply per-unit tax by quantity
   before allocation; previously tax was counted once per line.
8. **Discount / loyalty allocation invariant.** `discount_total`,
   `coupon_discount`, shipping and the loyalty adjustment are split
   proportionally by group subtotal with the remainder absorbed
   deterministically, so `SUM(orders.grand_total) === cart grand_total`
   exactly (REQ-079-005) — loyalty is kept in its own bucket.
9. **Payment initiated after commit, result in the response.**
   `CheckoutService` returns a `CheckoutResult{invoice, created, payment,
   paymentUnavailable}`; the controller answers
   `data = {invoice, payment: {status, redirect_url, gateway_reference}|null}`
   with 201/200, 422 (`errors.payment` + `errors.invoice_id`, invoice
   persisted) or 503 (`errors.invoice_id`, Payment module unbound). The
   request gains optional `payment_method`.
10. **Auto-refund on paid-order cancellation.** `OrderService::handleCancellation()`
    initiates a refund of the unrefunded remainder for `paid` /
    `partial_refund` orders (idempotency key `order-cancel:{id}`,
    `DB::afterCommit`; a refund failure is logged, never blocks cancellation).
11. **Invoice auto-cancel when all children are cancelled.** New listener
    `CancelInvoiceWhenAllOrdersCancelled` moves the invoice to `cancelled`
    once its last live order is cancelled.
12. **FK `RESTRICT` instead of `CASCADE`.** `orders.invoice_id`,
    `payments.invoice_id` and `payment_intents.invoice_id` restrict on delete —
    ledger rows never vanish as a side effect of an invoice delete.
13. **`profit` and `refunds` reports.** `DatabaseReportGenerator` gains the two
    types on all three surfaces; `revenue` now nets refunds
    (`paid_total`, `refunded_total`, `net_revenue`) and `products` rows carry
    `refunded`. Vendor attribution uses the frozen `order_items.vendor_id`
    snapshot, never `payments.order_id`.

Contract deltas are recorded in `contracts/endpoints.md` (same date);
`documentation/api-reference.md` and the four Postman collections were
regenerated against `php artisan route:list` on 2026-09-04.
