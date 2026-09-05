# Phase 1 Data Model: Multi-Vendor Checkout

All changes below are made by **editing existing migration files in place**
(`Modules/Order/Database/migrations/2026_06_20_190000_create_orders_table.php`,
`Modules/Invoice/Database/migrations/2026_09_03_100000_create_invoices_table.php`,
`Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php`),
per the spec's Clarifications — no production data exists, so no additive
migration or backfill is needed. Column lists below show the **new,
complete** shape, not a diff.

## `orders` (modified)

| Column | Type | Notes |
|---|---|---|
| ...(all existing columns unchanged)... | | |
| `invoice_id` | bigint unsigned nullable | **NEW.** FK → `invoices`, cascade delete. Every order created by this feature's checkout path has this set; never null for new data (nullable only because the column itself must allow it at the DB level — no order is ever inserted without it under the new `CheckoutService` flow) |

Index added: `(invoice_id)`.

Relationship added on the `Order` model: `invoice(): BelongsTo`.

## `invoices` (modified)

| Column | Type | Notes |
|---|---|---|
| ...(all existing columns unchanged — see `specs/078-invoice-module/data-model.md`)... | | |
| `invoiceable_type` / `invoiceable_id` | varchar / bigint unsigned, **nullable** | Changed from required to nullable. Retained for forward compatibility (a future non-Order invoiceable, e.g. Subscription) but **no longer used for the Order case** — an invoice's orders are read via `orders.invoice_id`, not this polymorphic pair |

No new columns on `invoices` itself — the relationship inverts via the new
`orders.invoice_id`, not a change to Invoice's own schema. Relationship
added on the `Invoice` model: `orders(): HasMany`.

## `payments` (modified)

| Column | Type | Notes |
|---|---|---|
| `order_id` | bigint unsigned, **nullable** | Changed from required to nullable — no longer the primary link for checkout-originated payments |
| `invoice_id` | bigint unsigned nullable | **NEW.** FK → `invoices`, cascade delete. The authoritative link for a checkout-originated payment |

Index added: `(invoice_id, status)`, mirroring the existing
`(order_id, status)` index (retained, now serves any remaining order-scoped
lookups such as historical reporting).

Relationship added on the `Payment` model: `invoice(): BelongsTo`.
`order(): BelongsTo` is retained but becomes nullable/optional.

## State machine changes

### `InvoiceStatus` (no new values — see `specs/078-invoice-module/data-model.md` §7 for the full enum)

Previously unreachable transition, now exercised:

```
draft --(not used by this feature)
issued  <- NEW ENTRY POINT: checkout creates the invoice directly at `issued`
issued --payment captured--> paid          (existing transition, now reachable)
issued --cancel() (all child orders cancelled)--> cancelled   (existing transition)
```

No change to `InvoiceStatus`'s cancellable/terminal value sets.

### `Order` status (unchanged enum, new entry timing)

`Order` rows are now created at checkout in the same pre-payment window as
their parent `Invoice` — this is not a new status, just confirmation that
`OrderStatus::PENDING` (today's checkout-time initial status) is unaffected
by this feature; only the *count* of orders created per checkout changes,
not any individual order's own lifecycle.

## Relationships (full picture after this feature)

```
Tenant 1---* Invoice 1---* Order 1---* OrderItem
                  |
                  +--1---1 Payment (nullable order_id, required invoice_id)
                  |
                  +--1---* CreditNote (unchanged from 078 — still references
                            the invoice directly, now via the invoice that
                            already has N orders instead of implicitly 1)

Order 1---1 Invoice (via orders.invoice_id — every order has exactly one
                      parent invoice under this feature)

Vendor 0..1---* Order (an order has at most one vendor_id across all its
                        items — enforced by construction: OrderGroupingService
                        never mixes vendors into one group)
```

> **Amendment 2026-09-05: `orders.vendor_id` added.** The `Vendor 0..1---* Order`
> relationship above is now a real column, not just a structural invariant:
> `orders.vendor_id` (`unsignedBigInteger`, nullable, FK → `vendors.id`
> `nullOnDelete`, index `(tenant_id, vendor_id)`) is stamped by `CheckoutService`
> from the vendor group; `NULL` = the `tenant` group (tenant/platform-owned
> products). `Order::vendor(): BelongsTo`, `Vendor::orders(): HasMany`.
> Vendor-surface scoping (`listForVendor`/`findOneForVendor`) and
> `OrderFilter::vendorId()` (also exposed as the `vendor_id` query param on the
> Admin/Tenant list endpoints) now match this column instead of deriving through
> `order_items.vendor_id` / `products.vendor_id`. `order_items.vendor_id` and
> `invoice_items.vendor_id` are always populated (fallback to the order's
> `vendor_id`) and keep governing line-level redaction (REQ-079-009). Admin and
> Tenant `OrderResource` expose `vendor_id` + `vendor {id, name, slug}`.

## Validation rules (from spec Functional Requirements)

- `orders.invoice_id` must reference an invoice with the same `tenant_id`
  as the order — enforced at creation time in `CheckoutService`, not by a
  DB-level cross-column constraint (MySQL cannot express "FK target's
  tenant_id must equal my tenant_id" declaratively; this mirrors how the
  rest of the schema already handles cross-table tenant consistency).
- `SUM(orders.grand_total WHERE invoice_id = X) == invoices.grand_total`
  for every invoice — REQ-079-005's invariant, verified by an automated
  test (`InvoiceOrderTotalsInvariantTest` per quickstart.md), not by a DB
  trigger (consistent with this codebase's `bcmath`-in-application-code
  convention for all money arithmetic).
- An `Order` created under this feature never has more than one distinct
  `vendor_id` across its `order_items` — enforced structurally by
  `OrderGroupingService` (it is a grouping function, not a runtime
  constraint check), so no new DB constraint is added; a feature test
  asserts the invariant instead.
- `payments.invoice_id` is required for any payment created via the new
  checkout flow; `payments.order_id` is written as `null` for these rows
  (it is not populated with "the first order" or any other order — doing
  so would misrepresent which order the money belongs to, per research.md
  §1).
