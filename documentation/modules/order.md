# Order Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Order`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`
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
| `Order` | `orders` | `tenant_id`, `user_id`, `order_number`, `status`, `currency`, `subtotal`, `discount_total`, `coupon_id`, `coupon_code`, `coupon_discount`, `tax_total`, `shipping_total`, `grand_total`, `payment_status`, `shipping_status`, `notes`, `placed_at` |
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

shipped → delivered     (carrier / customer confirms delivery)

delivered → refund_requested   (customer initiates return)

refund_requested → refunded    (refund processed)
refund_requested → confirmed   (refund rejected — back to delivered)
```

Transitions outside this graph throw `InvalidOrderStatusTransitionException` (422).

## Domain Events

| Event | Fired When | Listeners |
|---|---|---|
| `OrderPlaced` | Order created (status = pending) | Email + push to customer, push to tenant admin |
| `OrderConfirmed` | Payment webhook confirms payment | Confirm inventory, confirm coupon, clear cart, send email |
| `OrderStatusChanged` | Any status transition | Record history, notify customer |
| `OrderCancelled` | Order cancelled | Release inventory, release coupon, initiate refund if paid |
| `OrderDelivered` | Status → delivered | Send delivery notification to customer |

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

// Customer surface
POST             /api/checkout
GET              /api/orders
GET              /api/orders/{order}
POST             /api/orders/{order}/cancel    (only pending/confirmed)
```

## Order Number Format

```
{TENANT_CODE}-{YYYYMM}-{SEQUENCE_5_DIGITS}
Example: ACME-202601-00001
```

## Database Notes

- `UNIQUE(tenant_id, order_number)`
- Index: `INDEX(tenant_id, status, created_at)`, `INDEX(tenant_id, user_id, created_at)`
- Index: `INDEX(tenant_id, payment_status)`, `INDEX(tenant_id, shipping_status)`
- `order_items` stores immutable snapshots — variant/product FKs are informational only

## Dependencies

`Core`, `Tenant`, `User`, `Product`, `Cart`, `Inventory`, `Coupon`, `Shipping`, `Notification`
