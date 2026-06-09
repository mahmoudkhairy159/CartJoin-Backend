# Order & Checkout Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Full Checkout Flow

```mermaid
flowchart TD
  A[Customer reviews cart] --> B[POST /api/checkout]
  B --> C{Validate cart}
  C -->|fail: out of stock| ERR1[422 — item unavailable]
  C -->|fail: price changed| ERR2[422 — price changed]
  C -->|fail: coupon expired| ERR3[422 — coupon invalid]
  C -->|pass| D[Select shipping method]
  D --> E[Calculate server-side totals]
  E --> F{Reserve inventory atomically}
  F -->|race condition fail| ERR4[422 — stock insufficient]
  F -->|success| G[Create Order status=pending]
  G --> H[Snapshot order_items + addresses + coupon]
  H --> I[Create payment_intent via gateway]
  I --> J[Return intent data to frontend]
  J --> K{Customer pays}
  K -->|payment succeeds — webhook| L[Order → confirmed, payment_status=paid]
  L --> M[Confirm inventory reservations]
  M --> N[Confirm coupon redemption]
  N --> O[Clear cart]
  O --> P[Fire OrderConfirmed event → notifications]
  K -->|payment fails / timeout| Q[Release inventory reservations]
  Q --> R[Cancel coupon redemption pending]
  R --> S[Order → payment_failed or cancelled]
  S --> T[Fire OrderPaymentFailed event]
```

## Order Status State Machine

```
pending
  ├── confirmed     (payment_webhook: payment.succeeded)
  └── cancelled     (timeout / payment failed / admin cancel before payment)

confirmed
  ├── processing    (fulfillment team accepts order)
  └── cancelled     (admin cancel — triggers refund if payment captured)

processing
  ├── shipped       (shipment dispatched, tracking assigned)
  └── cancelled     (before dispatch — triggers refund)

shipped
  └── delivered     (carrier confirms or customer confirms delivery)

delivered
  └── refund_requested   (customer initiates return within return window)

refund_requested
  ├── refunded      (refund processed successfully)
  └── confirmed     (refund rejected — return to delivered)
```

Every transition is recorded in `order_status_history` with:
- `from_status`, `to_status`
- `changed_by_id`, `changed_by_type` (actor)
- `comment` (optional note)
- `created_at` timestamp

## Inventory Reservation at Checkout

Reservation is atomic — no application-level locks needed:

```sql
UPDATE inventory_balances
SET reserved = reserved + :qty
WHERE tenant_id = :tid
  AND variant_id = :vid
  AND location_id = :lid
  AND (on_hand - reserved) >= :qty
```

If 0 rows updated → stock is insufficient → checkout aborts for that item.

Reservation TTL: **15 minutes** (configurable). The `ReleaseExpiredReservationsJob`
runs every minute, finds reservations past `expires_at`, and:
1. Deletes the `inventory_reservations` row
2. Decrements `inventory_balances.reserved`
3. Marks the associated cart as expired

## Order Total Calculation (Server-Side Only)

```
subtotal        = Σ (resolve_price(variant) × quantity)
flash_discounts = Σ (regular_price - sale_price) per flash-sale item
coupon_discount = calculate_coupon(coupon, subtotal_after_flash)
tax             = (subtotal - coupon_discount) × tax_rate  (if tax_mode != none)
shipping        = selected shipping method rate
grand_total     = subtotal - flash_discounts - coupon_discount + tax + shipping
```

Client-submitted totals are **always ignored**. Payment intent is created
for the server-calculated `grand_total`.

## Order Number Format

```
{TENANT_CODE}-{YYYYMM}-{SEQUENCE_5_DIGITS}
Example: ACME-202601-00001
```

Sequence is atomic per tenant using a DB-level auto-increment or a
`SELECT MAX(order_number) FOR UPDATE` pattern within a transaction.

## Guest Checkout

Supported when `tenant_settings.allow_guest_checkout = true`:
- Cart uses `session_id` instead of `user_id`
- Order captures `user_id = NULL`; `guest_email` and `guest_phone` stored directly on order
- Order lookup for guests: email + order number (no auth required)
- On registration after order: retrospective link of guest orders to new account

## Post-Order Events

After `OrderPlaced` fires:
| Listener | Queue | Action |
|---|---|---|
| `SendOrderConfirmationEmail` | default | Email to customer with order summary |
| `NotifyTenantAdminNewOrder` | default | Push + database notification to tenant admin |

After `OrderConfirmed` fires (payment webhook):
| Listener | Queue | Action |
|---|---|---|
| `ConfirmInventoryReservations` | critical | Convert reservations → reduce `on_hand` |
| `ConfirmCouponRedemption` | default | Mark redemption confirmed |
| `SendOrderPaidEmail` | default | Email to customer confirming payment |
| `ClearCustomerCart` | default | Delete cart and items |
