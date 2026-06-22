# Cart Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Cart`
**Guard**: `auth:user-api` (User); guest carts use session
**Route file**: `user-api.php`
**Priority**: P1 — core shopping module; depends on Coupon and Shipping for estimates

## Responsibility

Manages User shopping carts: line items referencing product variants,
price snapshots recorded at add-time, coupon application, shipping estimation,
and cart expiry. Serves as the checkout entry point — the `CheckoutService`
(in the Order module) reads the cart and validates it before creating an order.

Guest carts use a `session_id` identifier and are merged into the authenticated
cart on login.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Cart` | `carts` | `tenant_id`, `user_id` (nullable), `session_id` (nullable), `coupon_id`, `coupon_code`, `coupon_discount`, `currency_id` (FK→currencies), `subtotal`, `discount_total`, `tax_total`, `shipping_total`, `grand_total`, `expires_at` |
| `CartItem` | `cart_items` | `cart_id`, `tenant_id`, `variant_id`, `quantity`, `unit_price`, `unit_discount`, `tax_amount`, `line_total` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `CartServiceInterface` | `CartService` |

### Key Service Methods
- `getOrCreate(int $userId, int $tenantId): Cart` — upsert active cart
- `getGuestCart(string $sessionId, int $tenantId): Cart`
- `mergeGuestCart(Cart $guestCart, Cart $authCart): Cart` — called on login
- `addItem(Cart $cart, int $variantId, int $qty): CartItem`
- `updateItem(CartItem $item, int $qty): CartItem` — qty = 0 removes the item
- `removeItem(CartItem $item): bool`
- `applyCoupon(Cart $cart, string $code): Cart`
- `removeCoupon(Cart $cart): Cart`
- `estimateShipping(Cart $cart, array $address): Collection` — returns available methods
- `recalculate(Cart $cart): Cart` — recomputes all totals server-side
- `validate(Cart $cart): CartValidationResult` — pre-checkout readiness check
- `expire(Cart $cart): void` — called by `ExpireCartsJob`

## Cart Total Calculation

```
subtotal       = Σ (resolve_price(variant) × quantity)
discount_total = flash_sale_savings + coupon_discount
tax_total      = (subtotal - discount_total) × tax_rate  (if tax_mode != none)
shipping_total = selected method rate (0 if not yet chosen)
grand_total    = subtotal - discount_total + tax_total + shipping_total
```

Recalculation runs on every cart mutation and always at checkout.
Client-submitted totals are ignored.

## API Endpoints

```
GET     /api/user/cart
POST    /api/user/cart/items              { variant_id, quantity }
PUT     /api/user/cart/items/{item}       { quantity }
DELETE  /api/user/cart/items/{item}
POST    /api/user/cart/coupon             { code }
DELETE  /api/user/cart/coupon
POST    /api/user/cart/shipping-estimate  { address }
```

## Business Rules

- All items in a cart belong to the same tenant — no cross-tenant mixing
- Cart items reference `product_variants`, never parent products
- `unit_price` snapshot at add-time; recalculated server-side at checkout
- Cart expiry: 24 hours for guests, 7 days for authenticated (configurable)
- On login: guest cart merged into authenticated cart; quantities summed for
  duplicate variants (up to available stock)
- A cart cannot be checked out if any item has quantity > available stock

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ExpireCartsJob` | Every 15 minutes | Mark expired carts, release inventory reservations |
| `PurgeExpiredGuestCartsJob` | Daily 02:00 | Hard-delete old guest carts |

## Database Tables

### `carts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `coupon_id` | bigint unsigned | nullable |
| `coupon_code` | varchar | nullable |
| `coupon_discount` | decimal(10,2) | default `0` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` | decimal(10,2) | default `0` |
| `discount_total` | decimal(10,2) | default `0` |
| `tax_total` | decimal(10,2) | default `0` |
| `shipping_total` | decimal(10,2) | default `0` |
| `grand_total` | decimal(10,2) | default `0` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, user_id)`, `INDEX(tenant_id, session_id)`

---

### `cart_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `cart_id` | bigint unsigned | FK → carts, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | — |
| `quantity` | integer | default `1` |
| `unit_price` | decimal(10,2) | default `0` |
| `unit_discount` | decimal(10,2) | default `0` |
| `tax_amount` | decimal(10,2) | default `0` |
| `line_total` | decimal(10,2) | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(cart_id, variant_id)`. Indexes: `INDEX(tenant_id, variant_id)`

## Dependencies

`Core`, `Tenant`, `User`, `Product`, `Coupon`, `Shipping`
