# Order Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 050
> **Module**: `Modules/Order/`

## Overview

Order converts a validated `Cart` into an immutable, auditable record —
frozen item/price/address snapshots, a guarded status state machine, and
vendor-scoped fulfillment visibility on a multi-vendor tenant. It is the
anchor module for the rest of this tier: `Payment` (051), `Refund` (052),
and `OrderReturn` (053) all build on top of it.

## Problem / Current State

`Modules/Order/` is genuinely scaffold-only — more so than several other
"Scaffolded"-labeled modules in this rollout turned out to be. Reading the
code confirms:

- **Present**: migrations for `orders`, `order_items`, `order_addresses`,
  `order_status_history`, `order_notes` (dated 2026-06-20, schema matches the
  doc exactly); Eloquent models with `Filterable` and correct relations; one
  stub `User/OrderController.php` (view-returning placeholders, no business
  logic); empty `admin-api.php`/`tenant-api.php`/`vendor-api.php` route
  files.
- **Missing entirely**: Contracts, Services, Repositories, Enums (no
  `OrderStatus`/`PaymentStatus`/`ShippingStatus` backed enums despite the
  doc defining exact enum value sets and this project's standing convention
  for every status-like column), ACL configs, Requests, Resources, tests.
- **No vendor sub-order schema exists at all.** The doc's own "Business
  Feature Brief" describes a full per-vendor sub-order model (independent
  vendor fulfillment status, a derived parent status like
  `partially_shipped`), but neither `orders` nor `order_items` has a
  `vendor_id` column, and there is no separate sub-order table anywhere in
  the migrations. This is an internal documentation inconsistency this spec
  must resolve (see Clarifications) — the actual vendor-fulfillment
  granularity in this codebase already lives one layer down, in
  `Shipping`'s `shipments.vendor_id` (nullable, per-shipment), not in Order
  itself.
- **Dependencies are a mix of already-real and still-specced code**: `Cart`
  (045, audited — `CartServiceInterface` exists today),
  `Inventory` (049, audited — `InventoryServiceInterface::reserve()`/
  `confirmReservation()`/`releaseReservation()` exist today and are
  confirmed atomic and correct), `Shipping` (047, audited —
  `ShipmentServiceInterface`/`ShippingCalculatorServiceInterface` exist
  today), `Coupon` (042, specced but not yet implemented per this rollout's
  human-run `/speckit.implement` rule — `CouponPriceResolverInterface` is
  designed but not yet code). `Payment` (051, next in this tier) does not
  exist yet at all — Order must define its own consumer-owned port for it
  (mirroring `Cart`'s own `CouponEligibilityInterface`/`ShippingEstimatorInterface`
  precedent: the consumer defines the interface when the producer doesn't
  exist yet).

## Outcome

`Modules/Order` gains a full Controller→Service→Repository→Model stack
across Admin (cross-tenant oversight)/Tenant (management)/Vendor (own-items
fulfillment)/User (checkout + own orders) surfaces; a `CheckoutServiceInterface`
implementing the documented 8-step flow with `Cart`→`Inventory`→`Coupon`
(when implemented)→`Shipping` orchestration and a caller-supplied
idempotency key preventing double placement; an `OrderServiceInterface` with
a guarded status state machine matching the doc's transition graph exactly;
vendor-scoped order-item visibility via a new denormalized `vendor_id`
column (per Clarifications); and baseline test coverage for the checkout
flow's atomicity guarantees.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Checkout, view own orders, cancel (pre-shipment) | Own orders, own tenant |
| Tenant Admin | `tenant-api` | View/manage all tenant orders, override status, add notes | Own tenant |
| Vendor Admin | `vendor-api` | View/fulfill own order items only, update fulfillment sub-status | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Read-only cross-tenant oversight | All tenants |

## User Stories

- As a **Customer**, I want checkout to convert my validated cart into a real order with frozen prices, so that what I see at checkout is exactly what I'm charged.
- As a **Customer**, I want a retried checkout submission to never create two orders for the same cart, so that a flaky network never double-charges me.
- As a **Vendor Admin**, I want to see only the line items I need to fulfill within my current tenant workspace, so that competitor order data never leaks to me.
- As a **Tenant Admin**, I want every status change recorded with who changed it and why, so that disputes have a clear audit trail.
- As a **maintainer**, I want Order to depend on Payment through an interface Order itself owns, so that Payment's (051) eventual implementation can be built and tested against a contract that already exists.

## Functional Requirements

### Checkout Orchestration

**REQ-050-001**: `CheckoutServiceInterface::checkout()` must perform, in
order, and atomically as a whole: cart validation (variants active/in-stock,
coupon still valid), address validation, shipping method selection, full
server-side total recalculation (never trusting client-submitted totals),
atomic inventory reservation for every line, order creation as an immutable
snapshot, and payment initiation via the Order-owned `PaymentInitiatorInterface`
port.
- Acceptance: Any failure at any step (e.g. insufficient stock on one line)
  aborts the entire checkout with no partial order, no partial reservation,
  and a specific, actionable error — never a generic 500.

### Idempotent Placement

**REQ-050-002**: A checkout request carries a caller-supplied idempotency
key; a retried request with the same key returns the original order instead
of creating a second one.
- Acceptance: Two identical checkout requests with the same idempotency key
  produce exactly one order and one inventory reservation set, verified even
  when both requests are sent concurrently.

### Order Status State Machine

**REQ-050-003**: `OrderServiceInterface::updateStatus()` only allows the
exact transitions in the doc's state machine
(`pending→{confirmed,cancelled}`, `confirmed→{processing,cancelled}`,
`processing→{shipped,cancelled}`, `shipped→delivered`,
`delivered→refund_requested`, `refund_requested→{refunded,confirmed}`);
every other transition throws `InvalidOrderStatusTransitionException` (422).
Only a Tenant Admin (or Platform Admin) may transition an order to
`cancelled` once it has reached `processing` — a Vendor Admin may advance
their own items' fulfillment status forward (e.g. contributing to
`processing→shipped`) but can never cancel.
- Acceptance: Every allowed transition writes an `order_status_history` row
  (from/to/actor/comment); every disallowed transition is rejected before
  any write happens; a Vendor Admin's attempt to cancel a `processing` order
  is rejected regardless of whether the order contains their own items.

### Vendor Order-Item Scoping

**REQ-050-004**: A Vendor Admin can list and view only the order items
belonging to their own products, scoped to their active (approved) tenant
workspace — never a full order belonging partly to another vendor. Vendor
ownership is derived via a join through `order_items.variant_id →
product_variants.product_id → products.vendor_id` at query time — no new
`vendor_id` column on `order_items` — matching the lightweight-join pattern
already established in `Shipping` and `Inventory`. The order's aggregate
`shipping_status` is computed by reading `Shipping`'s own per-vendor
`shipments` rows for the order (grouping by `vendor_id`), not by a new
Order-owned sub-order concept.
- Acceptance: A Vendor Admin's order-item list/detail endpoints return 404
  for any item not belonging to their own vendor in the resolved tenant,
  reusing the dual-scoping pattern already established in `Shipping` (047)
  and `Inventory` (049) — not a new, third implementation of the same rule.
  A multi-vendor order with some shipments dispatched and others pending
  shows an aggregate status (e.g. "partially shipped") derived purely by
  reading Shipping's existing data, with no new Order-side status field
  beyond the documented `status`/`shipping_status` columns.

### Vendor Buyer-PII Redaction

**REQ-050-006**: A Vendor-guard order/order-item resource exposes only the
buyer's name and shipping address — never email or phone — matching the
same MVP PII policy already stated for Shipping's Vendor surface.
- Acceptance: The Vendor `OrderResource`/`OrderItemResource` never include
  an `email` or `phone` field under any circumstance in this MVP.

### Immutable Financial Snapshot

**REQ-050-005**: Once an order is placed, `orders.subtotal/discount_total/
tax_total/shipping_total/grand_total` and every `order_items` row's price
fields never change — corrections happen exclusively through `Refund` (052),
never by mutating the order.
- Acceptance: No `OrderService` method exposes a way to edit a placed
  order's totals or item prices directly.

## Compliance Gaps

> IMPLEMENT spec — this section lists doc-vs-schema inconsistencies found
> while speccing, not code-vs-doc compliance gaps (there is no code yet).

| Gap | Source | Severity |
|---|---|---|
| Doc's Business Feature Brief describes per-vendor sub-order status independent of the parent order, but no schema anywhere supports it (no `vendor_id` on `orders`/`order_items`, no sub-order table) | `documentation/modules/order.md` internal inconsistency | Resolved via Clarifications |
| No `OrderStatus`/`PaymentStatus`/`ShippingStatus` backed enums exist despite the doc defining exact value sets and every other mature module in this codebase following the enum-helper convention for status columns | Constitution Principle III | Medium |

## Success Criteria

- A cart with valid, in-stock items converts to a placed order end-to-end, with server-computed totals matching exactly what the customer saw at checkout.
- No sequence of retried or concurrent checkout requests with the same idempotency key ever produces more than one order.
- Every order status transition outside the documented graph is rejected before any data changes.
- A Vendor Admin's order visibility never crosses vendor or tenant boundaries.

## Tenant Isolation Rules

- `orders`, `order_items`, `order_addresses`, `order_status_history`, and
  `order_notes` are all scoped to a single tenant via their own `tenant_id`
  column; `tenant_id` is always resolved from context (authenticated user's
  tenant, or the Tenant/Vendor guard's resolved workspace), never the
  request body.
- Vendor-guard order-item access is dual-scoped: `vendor_id` (derived via
  join through product ownership, per Clarifications — no denormalized
  column) + `tenant_id` (resolved context) + the tenant–vendor `approved`
  link, mirroring `047-shipping-audit`'s
  `ensureVendorOwnsOrderItems()`/`ensureVendorApproved()` pattern exactly
  rather than reinventing it.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Order` | Immutable checkout snapshot; one per placed cart | Yes |
| `OrderItem` | Immutable line-item snapshot | Yes; vendor ownership derived via join (no new column), per Clarifications |
| `OrderAddress` | Frozen billing/shipping address at placement time | Yes (via parent) |
| `OrderStatusHistory` | Append-only status transition audit log | Yes (via parent) |
| `OrderNote` | Internal/external note on an order | Yes (via parent) |

## Reference Modules

- `Cart` (`045-cart-audit`) — the "consumer owns the port when the producer doesn't exist yet" pattern (`CouponEligibilityInterface`/`ShippingEstimatorInterface`), reused here for `PaymentInitiatorInterface`.
- `Shipping` (`047-shipping-audit`) / `Inventory` (`049-inventory-audit`) — the vendor dual-scoping pattern (`ensureVendorOwnsOrderItems`/`ensureVendorApproved`) this spec's REQ-050-004 reuses exactly.
- `Coupon` (`042-coupon`) — the `CouponPriceResolverInterface` contract Order's checkout step 1 (cart/coupon validation) calls, once implemented.

## Documentation Sources

- `documentation/modules/order.md`
- `documentation/business-rules.md`
- `documentation/workflows/order-checkout.md`
- `.specify/memory/constitution.md`
- `specs/045-cart-audit/spec.md`, `specs/047-shipping-audit/spec.md`, `specs/049-inventory-audit/spec.md`, `specs/042-coupon/spec.md`

## Edge Cases

- Payment succeeds but the webhook arrives before the order row's `pending` state has committed (race between `createOrder()` and `initiatePayment()`'s async callback) — the doc's own Risk section requires "never charge without an order row existing first"; REQ-050-001's ordering (create order, then initiate payment) already satisfies this by construction.
- A cart line's stock is depleted between `validateCart()` (step 1) and `reserveInventory()` (step 5) by a concurrent buyer — the atomic reservation UPDATE (already correct in Inventory, per 049) naturally handles this: it either succeeds or throws, aborting the whole checkout per REQ-050-001.
- A vendor is suspended (tenant approval revoked) while they have open order items — per Shipping's (047) own precedent, this blocks *new* vendor actions on those items but does not hide the items from the Tenant Admin's own oversight view.

## Assumptions

- `PaymentInitiatorInterface` is owned by `Modules/Order` (not `Modules/Payment`), mirroring Cart's precedent for a producer that doesn't exist yet; once `051-payment` implements a concrete `PaymentService`, it binds to this interface.
- Order export (`export(array $filters): string`, queued job returning a job id) reuses the existing queued-export pattern already established elsewhere in the codebase (e.g. `ImportExport` module conventions) — not re-derived from scratch here.

## Dependencies

- **Requires**: `Cart` (045), `Inventory` (049), `Shipping` (047), `Coupon` (042, spec only — Order's checkout gracefully degrades to "no coupon" if Coupon isn't implemented yet, mirroring Cart's own `FeatureUnavailableException` lazy-port pattern).
- **Enables**: `Payment` (051), `Refund` (052), `OrderReturn` (053) — all three are explicitly sequenced after this spec in the tier.

## Out of Scope

- `Payment`'s own implementation (051) — this spec only defines the `PaymentInitiatorInterface` port Order calls through.
- `Refund`'s and `OrderReturn`'s own workflows (052/053) — the `refund_requested`/`refunded` states exist in Order's state machine, but the logic that gets an order into/out of them belongs to those specs.
- Order export's file-format details and queue implementation specifics — reuses an existing established pattern per Assumptions, not designed fresh here.

## Clarifications

### Session 2026-07-10

- Q: Should Order add a denormalized `vendor_id` to `order_items` plus its own sub-order status concept, or derive vendor ownership via join (matching Shipping/Inventory) with `shipping_status` aggregated from Shipping's existing per-vendor shipments? → A: No new column — derive vendor ownership via join; `shipping_status` aggregates from Shipping's existing per-vendor `shipments` rows, not a new Order-owned concept
- Q: What should Vendor Admins see about the buyer when fulfilling an order? → A: Name + shipping address only — no email/phone exposed to Vendor Admins by default (matches Shipping's own already-stated MVP rule)
- Q: Who may cancel an order after it reaches `processing`? → A: Tenant Admin only — a Vendor Admin can advance status forward but never cancel once `processing`

---

## Amendments

### 2026-08-03 — findings from the Edge comparative review

This spec is **implemented and merged**; nothing below reopens it. These are
notes recording where later specs in this tier touch Order's tables, and one
known gap in the shipped behaviour.

**1. Zero-total orders are currently unpayable (known gap, fixed by `051`).**
`CheckoutService::createOrder()` sets `payment_status = pending`
unconditionally, including when `grand_total` is `0.00`. Once Coupon (042),
GiftCard (059) or Loyalty (060) can fully cover an order, such an order has
nothing for a gateway to charge and will sit `pending` indefinitely. The fix
belongs in `051-payment` (REQ-051-008: a synthetic `system_credit` capture that
lets the order reconcile through the normal path), **not** in a special case in
Order's own state machine. No change to this spec's requirements is needed.

**2. Columns added to `orders` / `order_items` by later modules.** Each is
owned by the module that writes it, and its migration lives in that module's
`Database/migrations/` — Order's own migrations stay closed:

| Column | Owner | Purpose |
|---|---|---|
| `orders.paid_at` | `051-payment` | Capture timestamp |
| `orders.payment_status` += `awaiting_confirmation`, `pending_approval` | `051-payment` | Manual (COD / bank transfer) capture states |
| `orders.refunded_total` | `052-refund` | Order-level refund rollup |
| `order_items.refunded_amount`, `refunded_qty` | `052-refund` | Per-line refundable balance |
| `order_items.vendor_id` | AUTH-001 hardening | Immutable placement-time vendor snapshot; always populated (fallback to the order's `vendor_id`); governs line-level redaction |
| `orders.vendor_id` | `079-multi-vendor-checkout` amendment (2026-09-05) | Nullable FK → `vendors` (`nullOnDelete`, index `(tenant_id, vendor_id)`) stamped from the checkout vendor group; `NULL` = tenant/platform-owned products. Vendor-surface scoping key and the Admin/Tenant `vendor_id` list filter — supersedes the 2026-07-10 "derive via join" clarification |

`Modules/Order/App/Enums/PaymentStatus.php` gains the two new cases via `051`'s
task T040; its value set must stay identical to
`documentation/modules/payment.md` § Payment Status Reference.

**3. REQ-050-005 (immutable financial snapshot) is reinforced, not weakened, by
the above.** The refund columns are *additive* — a placed order's
`subtotal`/`discount_total`/`tax_total`/`shipping_total`/`grand_total` and its
item prices still never change. "What the customer actually kept" is
`grand_total − refunded_total`, never a mutated `grand_total`. The existing
`test_update_status_does_not_change_totals` guard remains correct and should be
extended to cover the refund path when `052` lands.

**4. Order numbers are not gapless.** `generateOrderNumber()` derives its
sequence from a monthly `COUNT(*)`, which is neither gapless nor race-free.
This is fine for an order number, which carries no legal requirement — but it
is exactly why the planned `Invoice` module (spec `076-invoice`) needs its own
row-locked sequence rather than reusing this. See
`documentation/modules/invoice.md` § Gapless numbering under concurrency. No
change to Order is implied.
