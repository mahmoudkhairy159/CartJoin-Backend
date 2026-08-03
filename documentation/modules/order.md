# Order Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — full Controller→Service→Repository→Model stack across Admin/Tenant/Vendor/User surfaces with checkout orchestration, status state machine, vendor scoping, PII redaction, RBAC, and tests. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Order`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — depends on Cart, Inventory, Coupon, Shipping being ready

## Responsibility

Manages the full order lifecycle from checkout placement through delivery and
refund. Orders are immutable snapshots: once placed, all totals, item prices,
addresses, and applied discounts are frozen in the order record. State changes
happen exclusively through validated status transitions recorded in
`order_status_history`. The `CheckoutService` orchestrates the multi-step
checkout flow that produces an order.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Order` | `orders` | `tenant_id`, `user_id`, `order_number`, `status`, `currency_id` (FK→currencies), `subtotal`, `discount_total`, `coupon_id`, `coupon_code`, `coupon_discount`, `tax_total`, `shipping_total`, `grand_total`, `payment_status`, `shipping_status`, `notes`, `placed_at` |
| `OrderItem` | `order_items` | `order_id`, `tenant_id`, `variant_id`, `product_id`, `product_name`, `variant_name`, `sku`, `unit_price`, `unit_discount`, `tax_amount`, `quantity`, `line_total`, `image_url` |
| `OrderAddress` | `order_addresses` | `order_id`, `tenant_id`, `type` (billing\|shipping), `first_name`, `last_name`, `phone`, `address_line_1`, `address_line_2`, `city`, `state`, `country`, `postal_code` |
| `OrderStatusHistory` | `order_status_history` | `order_id`, `tenant_id`, `from_status`, `to_status`, `comment`, `changed_by_id`, `changed_by_type` |
| `OrderNote` | `order_notes` | `order_id`, `tenant_id`, `body`, `is_internal`, `created_by_id`, `created_by_type` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `CheckoutServiceInterface` | `CheckoutService` |
| `OrderServiceInterface` | `OrderService` |

### Key Service Methods — CheckoutService
Orchestrates the full 8-step checkout flow:
1. `validateCart()` — variants active, in stock, coupon valid
2. `validateAddresses()` — billing + shipping addresses provided
3. `selectShippingMethod()` — shipping method ID validated
4. `calculateTotals()` — server-side subtotal / discount / tax / shipping
5. `reserveInventory()` — atomic DB UPDATE for all cart items
6. `createOrder()` — immutable snapshot of all data
7. `initiatePayment()` — delegate to PaymentService
8. On payment webhook: `confirmOrder()` or `failOrder()`

### Key Service Methods — OrderService
- `list(array $filters): LengthAwarePaginator`
- `getByOrderNumber(string $number, int $tenantId): Order`
- `updateStatus(Order $order, string $status, $actor, ?string $comment): Order`
- `cancel(Order $order, $actor, string $reason): Order`
- `addNote(Order $order, string $body, bool $isInternal, $actor): OrderNote`
- `export(array $filters): string` — job_id for async export

## Order Status State Machine

```
pending → confirmed     (payment webhook: payment.succeeded)
pending → cancelled     (timeout / payment failed / admin cancel)

confirmed → processing  (fulfillment team picks up)
confirmed → cancelled   (admin cancel — triggers auto-refund)

processing → shipped    (shipment dispatched + tracking)
processing → cancelled  (before dispatch — triggers auto-refund)

shipped → delivered     (carrier / User confirms delivery)

delivered → refund_requested   (User initiates return)

refund_requested → refunded    (refund processed)
refund_requested → confirmed   (refund rejected — back to delivered)
```

Transitions outside this graph throw `InvalidOrderStatusTransitionException` (422).

## Domain Events

| Event | Fired When | Listeners |
|---|---|---|
| `OrderPlaced` | Order created (status = pending) | Email + push to User, push to tenant admin |
| `OrderConfirmed` | Payment webhook confirms payment | Confirm inventory, confirm coupon, clear cart, send email |
| `OrderStatusChanged` | Any status transition | Record history, notify User |
| `OrderCancelled` | Order cancelled | Release inventory, release coupon, initiate refund if paid |
| `OrderDelivered` | Status → delivered | Send delivery notification to User |

## ACL Permission Keys (`config/acl.php`)

```
orders.show
orders.update_status
orders.cancel
orders.add_note
orders.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/orders
GET              /api/admin/orders/{order}

// Tenant admin surface
GET              /api/tenant/orders
GET|PUT          /api/tenant/orders/{order}
POST             /api/tenant/orders/{order}/cancel
POST             /api/tenant/orders/{order}/notes
GET              /api/tenant/orders/export

// user surface
POST             /api/user/checkout
GET              /api/user/orders
GET              /api/user/orders/{order}
POST             /api/user/orders/{order}/cancel    (only pending/confirmed)
```

## Order Number Format

```
{TENANT_CODE}-{YYYYMM}-{SEQUENCE_5_DIGITS}
Example: ACME-202601-00001
```

## Database Tables

### `orders`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | nullable; FK → users, set null |
| `order_number` | varchar | — |
| `status` | enum(pending, confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded) | default `pending` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` | decimal(12,2) | default `0` |
| `discount_total` | decimal(12,2) | default `0` |
| `coupon_id` | bigint unsigned | nullable |
| `coupon_code` | varchar | nullable |
| `coupon_discount` | decimal(12,2) | default `0` |
| `tax_total` | decimal(12,2) | default `0` |
| `shipping_total` | decimal(12,2) | default `0` |
| `grand_total` | decimal(12,2) | default `0` |
| `payment_status` | enum(pending, paid, failed, refunded, partial_refund) | default `pending` |
| `shipping_status` | enum(pending, processing, shipped, delivered, returned) | default `pending` |
| `notes` | text | nullable |
| `placed_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, order_number)`. Indexes: `INDEX(tenant_id, status)`, `INDEX(tenant_id, user_id)`, `INDEX(tenant_id, payment_status)`, `INDEX(tenant_id, shipping_status)`

---

### `order_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `order_id` | bigint unsigned | FK → orders, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | nullable (soft ref, no FK) |
| `product_id` | bigint unsigned | nullable (soft ref, no FK) |
| `product_name` | varchar | immutable snapshot |
| `variant_name` | varchar | nullable; snapshot |
| `sku` | varchar | nullable; snapshot |
| `unit_price` | decimal(12,2) | default `0` |
| `unit_discount` | decimal(12,2) | default `0` |
| `tax_amount` | decimal(12,2) | default `0` |
| `quantity` | integer | default `1` |
| `line_total` | decimal(12,2) | default `0` |
| `image_url` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(order_id)`, `INDEX(tenant_id, variant_id)`

---

### `order_addresses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `order_id` | bigint unsigned | FK → orders, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `type` | enum(billing, shipping) | default `shipping` |
| `first_name` | varchar | — |
| `last_name` | varchar | — |
| `phone` | varchar | nullable |
| `address_line_1` | varchar | — |
| `address_line_2` | varchar | nullable |
| `city` | varchar | nullable |
| `state` | varchar | nullable |
| `country` | varchar | nullable |
| `postal_code` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(order_id, type)`

---

### `order_status_history`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `order_id` | bigint unsigned | FK → orders, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_status` | varchar | nullable |
| `to_status` | varchar | — |
| `comment` | text | nullable |
| `changed_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `changed_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(order_id)`

---

### `order_notes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `order_id` | bigint unsigned | FK → orders, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `body` | text | — |
| `is_internal` | tinyint unsigned | default `1` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(order_id)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Product`, `Cart`, `Inventory`, `Coupon`, `Shipping`, `Notification`

---

## Order — Business Feature Brief

### Problem & outcome

Orders are the system of record for money and promises; they must be immutable, auditable, and — on a marketplace — splittable per vendor. Outcome: placement converts a validated cart into an immutable order (item/price/address snapshots), routes vendor sub-orders, and drives a guarded status lifecycle with full history.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Place, view own orders, cancel (pre-shipment), request return | Own orders in one tenant |
| Tenant Admin | `auth:tenant-api` | View/manage all tenant orders, override statuses, refund initiation | Own tenant |
| Vendor Admin | `auth:vendor-api` | View/fulfill own sub-orders only; update fulfillment status | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant oversight, dispute context | All tenants |

### Vendor-admin user stories (MVP)

- As a **vendor admin**, I want to see only my vendor's sub-orders in my current workspace, so that competitor data never leaks.
  - Acceptance: list/show dual-scoped; a sub-order of another vendor → **404**; buyer PII limited to what fulfillment needs (name, shipping address — not email/phone unless tenant policy allows).
- As a **vendor admin**, I want to move my sub-order `confirmed → processing → shipped`, so that buyers see real progress.
  - Acceptance: allowed transitions enforced server-side per actor; every change writes `order_status_history` (actor type/id, from, to, note).
- As a **tenant admin**, I want the parent order status derived from sub-order statuses, so that mixed fulfillment states are honest (e.g. `partially_shipped`).

### Marketplace-specific scenarios

- **Single-seller tenant** — exactly one implicit sub-order; parent == child status.
- **Multi-vendor tenant** — cross-vendor cart splits into per-vendor sub-orders sharing one payment; shipping is per sub-order; cancellation of one sub-order triggers partial refund math.
- **Vendor on multiple tenants** — sub-order queries always workspace-scoped; a vendor's consolidated view across tenants is Phase 2.

### Notifications & audit

Notify buyer on every status change; vendor admin on new sub-order; tenant admin on cancellations/failures. Audit: status history is append-only; totals never mutate after placement (adjustments live in Refund).

### KPIs / reports

Orders/GMV per period, split-order ratio, fulfillment SLA per vendor, cancellation rate by cause.

### Risks & edge cases

Payment success/order creation atomicity (create order `pending` first, webhook confirms — never charge without an order row); double placement from client retries (idempotency key per cart); vendor suspension with open sub-orders (allow fulfillment, block new); rounding drift across split totals (sub-order sums must equal parent totals exactly — allocate remainders deterministically).

### Resolved decisions (from Clarifications)

1. **Buyer PII visibility for vendor admins**: Vendor `OrderResource`/`OrderItemResource` are separate resource classes that structurally omit `email`/`phone` — they never reference those fields at all. Only buyer name and shipping address are exposed to vendor admins.
2. **Parent-order status derivation**: No `vendor_id` denormalization column was added. Vendor ownership is derived via join (`order_items.variant_id → product_variants.product_id → products.vendor_id`). `shipping_status` aggregates from Shipping's existing per-vendor shipments. The single-seller case treats parent == child status; multi-vendor aggregation is deferred to a future phase.
3. **Cancellation past `processing`**: Tenant Admin and Platform Admin only. Vendor Admin may cancel at `pending`/`confirmed` but not beyond `processing`.
