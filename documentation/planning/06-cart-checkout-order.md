# 06 — Cart, Checkout & Order Lifecycle

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Cart Architecture

### Cart Ownership
- **Authenticated users**: one active cart per `(tenant_id, user_id)`


### Cart Invariants
1. All items in a cart must belong to the same tenant.
2. Cart items reference `product_variants`, never parent products directly.
3. Price snapshots are recorded at add-time (`unit_price` in `cart_items`)
   but are **re-validated** at checkout — never trust stored snapshots for
   final payment calculation.
4. Carts expire after a configurable TTL (default 7 days for authenticated
   users). A scheduled job purges expired carts and releases inventory
   reservations. Only authenticated users can have a cart — there is no
   guest/session cart support.

### Cart Operations

| Action            | Description                                                                                  |
| ----------------- | -------------------------------------------------------------------------------------------- |
| Add item          | Validate tenant, stock availability, max quantity per item; create or increment `cart_items` |
| Update quantity   | Re-validate stock; 0 = remove item                                                           |
| Remove item       | Delete `cart_item`; release any pre-reservation                                              |
| Apply coupon      | Validate coupon eligibility; attach to cart; recalculate totals                              |
| Remove coupon     | Detach from cart; recalculate totals                                                         |
| Estimate shipping | Given destination address, compute available shipping methods and rates                      |
| Validate cart     | Pre-checkout check: all items in stock, prices valid, coupon still valid                     |

---

## Checkout Flow

```
User initiates checkout
        │
        ▼
[1] Validate Cart
    - All variants active
    - All variants in stock (≥ quantity requested)
    - Coupon still valid (window, limit not exhausted)
    - Cart not expired
        │
        ▼
[2] Collect / Confirm Addresses
    - Billing address (required)
    - Shipping address (required unless digital/pickup)
        │
        ▼
[3] Select Shipping Method
    - Resolve shipping zone from destination address
    - Return applicable methods and rates
    - User selects method
        │
        ▼
[4] Calculate Final Totals (server-side only)
    - Subtotal = Σ(variant.price × quantity)
    - Discounts = flash sale adjustments + coupon discount
    - Tax = subtotal × tax_rate (if applicable)
    - Shipping = selected shipping rate
    - Grand total = subtotal - discounts + tax + shipping
        │
        ▼
[5] Reserve Inventory
    - Create `inventory_reservations` for each cart item
    - Reservation TTL = 15 minutes (configurable)
    - If any reservation fails (race condition): abort checkout,
      return which items are unavailable
        │
        ▼
[6] Create Order (status = pending)
    - Snapshot all immutable data into order_items
    - Snapshot addresses into order_addresses
    - Snapshot coupon into order fields
    - Create coupon_redemption record (status = pending)
        │
        ▼
[7] Initiate Payment
    - Create payment_intent via selected gateway
    - Return client_secret or redirect URL to frontend
        │
        ▼
[8] Payment Confirmation
    ┌─── Payment Succeeded
    │       - Update payment status → paid
    │       - Confirm inventory reservations → reduce on_hand
    │       - Confirm coupon redemption
    │       - Update order status → confirmed
    │       - Fire OrderPlaced event
    │       - Clear User's cart
    │
    └─── Payment Failed / Timeout
            - Release inventory reservations
            - Cancel coupon redemption (pending → released)
            - Update order status → cancelled (or payment_failed)
            - Fire OrderPaymentFailed event
```

---

## Order Lifecycle

### Status Transitions

```
pending
  ├─→ confirmed         (payment succeeded)
  └─→ cancelled         (payment failed / timeout / admin cancel)

confirmed
  ├─→ processing        (fulfillment team picks up order)
  └─→ cancelled         (admin cancel before ship — triggers refund)

processing
  ├─→ shipped           (shipment dispatched, tracking assigned)
  └─→ cancelled         (before dispatch — triggers refund)

shipped
  └─→ delivered         (carrier confirms / User confirms delivery)

delivered
  └─→ refund_requested  (User initiates return/refund)

refund_requested
  ├─→ refunded          (refund processed)
  └─→ confirmed         (refund rejected, back to delivered)
```

Rules:
- Every transition is recorded in `order_status_history` with actor reference.
- Orders in `delivered` or later status are fully immutable except for
  refund workflow.
- Cancellation after `confirmed` MUST trigger a refund initiation if
  payment was captured.

### Order Number Format
```
{TENANT_CODE}-{YEAR}{MONTH}-{SEQUENCE}
Example: ACME-202601-00001
```
Sequence is atomic per tenant using a DB-level sequence or optimistic locking.

### Order Totals Immutability
Once placed, order totals are never recalculated. They reflect the amounts
at the moment of placement. Adjustments (partial refund, credit) are tracked
separately in `refunds` and `payments`.

---

## Inventory Strategy

### Stock Lifecycle per Order

```
                Add to Cart           Checkout            Payment Success
Product Variant  [available: 10]  [reserved: 1]  [on_hand: 9, reserved: 0]
                  on_hand: 10       on_hand: 10        
                  reserved: 0       reserved: 1        
                  available: 10     available: 9       available: 9
```

### Reservation Expiry
A job (`ReleaseExpiredReservationsJob`) runs every minute to find reservations
past their `expires_at` and:
1. Delete the `inventory_reservations` record
2. Decrement `inventory_balances.reserved`
3. Cart status set to `expired`

### Stock Movement Types

| Type             | Trigger                                  | Effect on on_hand              |
| ---------------- | ---------------------------------------- | ------------------------------ |
| `in`             | Purchase order received                  | +qty                           |
| `out`            | Order fulfilled (payment confirmed)      | -qty                           |
| `adjustment_in`  | Manual count adjustment (positive)       | +qty                           |
| `adjustment_out` | Manual count adjustment (negative)       | -qty                           |
| `return`         | Refund processed, item returned to stock | +qty                           |
| `transfer`       | Stock moved between locations            | -qty from source, +qty to dest |

All movements create an `inventory_movements` record for the audit log.

### Oversell Prevention
Use a DB-level check at reservation creation:
```sql
UPDATE inventory_balances
SET reserved = reserved + :qty
WHERE tenant_id = :tid AND variant_id = :vid AND location_id = :lid
  AND (on_hand - reserved) >= :qty
```
If 0 rows updated → stock unavailable → return error to User.
This is an atomic operation that prevents race conditions.

---

## Coupon Application Rules

At checkout (server-side, every time):

1. Coupon exists for this tenant → `coupons.tenant_id = current_tenant`
2. Coupon is active → `is_active = true`
3. Coupon is within validity window → `starts_at <= NOW() <= ends_at`
4. Global usage limit not exceeded → `used_count < usage_limit_global` (if set)
5. per-user limit not exceeded →
   `COUNT(redemptions WHERE user_id = User) < usage_limit_per_User`
6. Minimum order amount met → `cart.subtotal >= min_order_amount` (if set)
7. Product/category eligibility → if `coupon_products` or `coupon_categories` rows
   exist, at least one cart item must match
8. First order only → if `first_order_only = true`, User must have 0 prior
   completed orders

Discount calculation:
- `percentage`: `discount = subtotal × (value / 100)`, capped at `max_discount_amount`
- `fixed`: `discount = MIN(value, subtotal)`
- `free_shipping`: `discount = shipping_total` (applied to shipping line only)

---

## Guest Checkout


- Order captures `user_id = 1` and 
- Guest cannot view order history without email + order number lookup

---

## Order Confirmation Communication

After `OrderPlaced` event fires, a listener dispatches:
- Email notification to User (order summary, estimated delivery)
- Email/push notification to tenant admin (new order alert)
- Database notification to tenant admin dashboard
- Optional SMS to User (configurable per tenant)
