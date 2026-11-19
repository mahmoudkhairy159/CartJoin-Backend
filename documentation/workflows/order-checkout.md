# Order & Checkout Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Full Checkout Flow

Spec `079-multi-vendor-checkout`: one checkout creates **one order per vendor group**
under **one umbrella invoice**, then initiates payment against the invoice *after* the
placement transaction commits.

Checkout is owned by **`Modules/Invoice`**, not `Modules/Order` — the unit of work is the
umbrella invoice, and the vendor-split orders are its children. The orchestration lives in
`Modules\Invoice\App\Services\CheckoutService` (vendor grouping in
`OrderGroupingService`), entered through
`Modules\Invoice\App\Http\Controllers\User\CheckoutController` and
`Http\Requests\User\Checkout\CheckoutRequest`, with the route registered in
`Modules/Invoice/routes/api.php`. The path and route name are unchanged for clients
(`POST /api/user/v1/checkout`, `user-api.checkout`). `Modules/Order` has **no buyer-facing
routes** — it owns only the post-checkout order lifecycle (status machine, fulfilment,
admin/tenant/vendor surfaces). Checkout messages come from the `invoice::app.checkout.*`
translation group.

```mermaid
flowchart TD
  A[User reviews cart] --> B[POST /api/user/v1/checkout — requires Idempotency-Key header]
  B --> C{Idempotency replay — invoice with same tenant+user+key?}
  C -->|hit| REPLAY[Return existing invoice — 200, gateway untouched]
  C -->|miss| D{Validate cart readiness}
  D -->|fail: inactive/insufficient stock| ERR1[422 — issues list]
  D -->|pass| E[Validate addresses + resolve shipping cost]
  E --> F[Quote current prices and coupon once for the selected rate + check quote revision]
  F --> G[Group items by vendor — allocate discounts/tax/shipping exactly]
  G --> H[Per group: create Order pending with orders.vendor_id = group vendor + snapshot items/addresses + reserve inventory]
  H --> I[Issue umbrella invoice — orders.invoice_id set]
  I --> J[Reserve coupon once against the invoice — refusal rolls back placement]
  J --> K[Clear cart + fire OrderPlaced afterCommit]
  K --> L[COMMIT]
  L --> M[Initiate payment against the invoice]
  M -->|port unbound| N[503 — invoice + orders persist pending]
  M -->|gateway error| O[422 errors.invoice_id — retry via POST orders/order/pay]
  M -->|intent created| P[201 — data = invoice + payment]
  M -->|zero external due| Q[paid instantly via system_credit]
  P --> R{User completes payment}
  R -->|webhook / manual capture succeeds| S[PaymentSucceeded → confirmOrder per order + invoice → paid]
  R -->|payment fails| T[PaymentFailed → failOrder per order → cancelled side effects]
```

## Order Status State Machine

```
pending
  ├── confirmed     (admin advance, or PaymentSucceeded → confirmOrder)
  └── cancelled     (payment failed via failOrder / buyer cancel while pending / admin cancel)

confirmed
  ├── processing    (fulfillment team accepts order)
  └── cancelled     (cancel — triggers refund if payment captured)

processing
  ├── shipped       (shipment dispatched, tracking assigned)
  └── cancelled     (Tenant Admin only — triggers refund)

shipped
  └── delivered     (carrier confirms)

delivered
  └── refund_requested   (return flow)

refund_requested
  ├── refunded      (refund processed successfully)
  └── confirmed     (refund rejected — back to confirmed)

cancelled, refunded   (terminal)
```

A vendor admin may cancel only at `pending`/`confirmed`; `processing` requires a Tenant
Admin. Every transition is recorded in `order_status_history` with:
- `from_status`, `to_status`
- `changed_by_id`, `changed_by_type` (actor)
- `comment` (optional note)
- `created_at` timestamp

## Inventory Reservation at Checkout

Reservation is atomic per line, inside the placement transaction:

```sql
UPDATE inventory_balances
SET reserved = reserved + :qty
WHERE tenant_id = :tid
  AND variant_id = :vid
  AND location_id = :lid
  AND (on_hand - reserved) >= :qty
```

If 0 rows updated → stock is insufficient → checkout aborts with no partial state.
Reservation TTL: **15 minutes** (configurable). The `ReleaseExpiredReservationsJob`
runs every minute, finds reservations past `expires_at`, and:
1. Deletes the `inventory_reservations` row
2. Decrements `inventory_balances.reserved`
3. Marks the associated cart as expired

## Order Total Calculation (Server-Side Only)

```
subtotal        = Σ (resolve_price(variant) × quantity)          — per vendor group, exact sums
discount_total  = line discounts + eligible merchandise coupon allocation + loyalty share
tax_total       = Σ (per-unit tax × quantity)                    — per vendor group
shipping        = selected shipping rate share - eligible shipping coupon allocation
grand_total     = subtotal - discount_total + tax + shipping
```

Allocation invariant: `SUM(orders.grand_total) === cart grand_total` exactly —
proportional splits truncate, the last group absorbs the remainder, and
overflow/shortfall is redistributed across groups with headroom.
Client-submitted totals are **always ignored**. The payment charges the invoice's
`external_payment_due` (grand total minus wallet/gift-card tenders).

## Order Number Format

```
{tenant_id padded to 3}-{YYYYMM}-{sequence padded to 5}
Example: 001-202609-00001
```

Uniqueness is `UNIQUE(tenant_id, order_number)`. Concurrency is serialized by one
`lockForUpdate()` on the **tenants row** plus a single `COUNT` of the tenant's orders
created in the current month — the lock exists even when the count is zero (first order
of the month). Vendor-split orders of one checkout receive consecutive numbers.

## Post-Order Events

After `OrderPlaced` fires (once per created order, after commit):
| Consumer module | Listener | Action |
|---|---|---|
| Webhook | `DispatchOutboundWebhook` | tenant outbound `order.placed` webhooks |

Other Order events fan out the same way (listeners registered in the owning modules):
`OrderConfirmed` → Commission capture + FlashSale sold-count; `OrderDelivered` → Loyalty
award + Review request job; `OrderCancelled` → Invoice auto-cancel check, Wallet release,
Webhook; `OrderStatusChanged` → Webhook. Order itself ships no listeners, jobs, or
notification emails — buyer communication today is the Invoice-available notification and
the manual-capture rejection notification.
