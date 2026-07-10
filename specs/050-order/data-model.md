# Data Model: Order Module Implementation

## New Migration

**`add_idempotency_key_to_orders_table`**: adds `idempotency_key` (nullable
varchar) to `orders`, with a `unique(['tenant_id', 'idempotency_key'])`
index (nulls excluded from the uniqueness check per standard MySQL/MariaDB
unique-index-with-NULL semantics). Additive, correct `down()`.

## Entities (existing schema, unchanged otherwise)

### Order (`orders` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | Resolved context, never request body |
| `user_id` | nullable bigint, FK set-null | — |
| `order_number` | varchar | Format `{TENANT_CODE}-{YYYYMM}-{SEQUENCE_5_DIGITS}` |
| `status` | enum → **new `OrderStatus` backed enum cast** | 8 values per doc |
| `payment_status` | enum → **new `PaymentStatus` backed enum cast** | 5 values per doc |
| `shipping_status` | enum → **new `ShippingStatus` backed enum cast** | 5 values per doc; for multi-vendor orders this is an aggregate computed from `Shipping`'s per-vendor `shipments`, per Clarifications |
| `subtotal`/`discount_total`/`tax_total`/`shipping_total`/`grand_total` | decimal(12,2) | Frozen at placement; never mutated after (REQ-050-005) |
| `idempotency_key` | **nullable varchar — NEW (REQ-050-002)** | Unique per `(tenant_id, idempotency_key)` |

### OrderItem (`order_items` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `variant_id` / `product_id` | nullable bigint, soft ref | Used to derive vendor ownership via join (no new column, per Clarifications) |
| `product_name`/`variant_name`/`sku`/`unit_price`/`unit_discount`/`tax_amount`/`quantity`/`line_total` | — | Immutable snapshot fields, frozen at placement |

### OrderAddress / OrderStatusHistory / OrderNote (unchanged)

No changes — existing schema is sufficient as documented.

## New Backed Enums

- **`OrderStatus`**: `Pending`, `Confirmed`, `Processing`, `Shipped`, `Delivered`, `Cancelled`, `RefundRequested`, `Refunded` — standard helper set.
- **`PaymentStatus`**: `Pending`, `Paid`, `Failed`, `Refunded`, `PartialRefund` — standard helper set.
- **`ShippingStatus`**: `Pending`, `Processing`, `Shipped`, `Delivered`, `Returned` — standard helper set.

## New Contracts (no schema)

- **`CheckoutServiceInterface::checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Order`**
- **`OrderServiceInterface::updateStatus(Order $order, OrderStatus $to, mixed $actor, ?string $comment = null): Order`**
- **`PaymentInitiatorInterface::initiate(Order $order): PaymentInitiationResult`** — consumer-owned port for `051-payment`.

## State / Lifecycle

`Order.status` follows the doc's exact transition graph (see spec.md REQ-050-003), with the added actor restriction that only Tenant/Platform Admin may transition to `cancelled` once `status` is past `pending`/`confirmed` (i.e. at or beyond `processing`), per Clarifications. Every transition writes one `OrderStatusHistory` row.
