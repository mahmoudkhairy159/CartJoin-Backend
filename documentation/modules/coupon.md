# Coupon Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Coupon`
**Guards**: `auth:admin`, `auth:tenant-admin`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P1 — needed before Cart and Checkout can apply discounts

## Responsibility

Manages tenant-scoped coupon codes: creation, eligibility rule definition,
validity window control, and redemption tracking. The `CouponValidationService`
is called by the Cart module (on application) and the Order module (at checkout).
Coupon eligibility is always re-validated at checkout — never trusted from cart state alone.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Coupon` | `coupons` | `tenant_id`, `code`, `name`, `description`, `type` (percentage\|fixed\|free_shipping), `value`, `min_order_amount`, `max_discount_amount`, `usage_limit_global`, `usage_limit_per_customer`, `used_count`, `is_active`, `starts_at`, `ends_at`, `first_order_only` |
| `CouponProduct` | `coupon_products` | `coupon_id`, `product_id` |
| `CouponCategory` | `coupon_categories` | `coupon_id`, `category_id` |
| `CouponRedemption` | `coupon_redemptions` | `coupon_id`, `tenant_id`, `user_id`, `order_id`, `discount_amount`, `status` (pending\|confirmed\|released) |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `CouponServiceInterface` | `CouponService` |
| `CouponValidationServiceInterface` | `CouponValidationService` |

### Key Service Methods — CouponService
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): Coupon`
- `update(Coupon $coupon, array $data): Coupon`
- `delete(Coupon $coupon): bool` — not allowed if redemptions exist
- `getRedemptions(Coupon $coupon): LengthAwarePaginator`

### Key Service Methods — CouponValidationService
- `validate(string $code, Cart $cart, ?User $user): CouponValidationResult` — returns valid + calculated discount or error
- `apply(Coupon $coupon, Cart $cart): Cart`
- `createRedemption(Coupon $coupon, Order $order, User $user): CouponRedemption` — status = pending
- `confirmRedemption(CouponRedemption $redemption): void` — after payment success
- `releaseRedemption(CouponRedemption $redemption): void` — after payment fail / order cancel

## Discount Calculation Rules

| Type | Formula |
|---|---|
| `percentage` | `discount = MIN(subtotal × value/100, max_discount_amount)` |
| `fixed` | `discount = MIN(value, subtotal)` |
| `free_shipping` | `discount = shipping_total` (applied to shipping line only) |

## Eligibility Checks (all must pass)

1. `coupons.tenant_id = currentTenantId()`
2. `is_active = true`
3. `starts_at <= NOW() <= ends_at`
4. `used_count < usage_limit_global` (if set)
5. Customer redemptions < `usage_limit_per_customer` (if set)
6. `cart.subtotal >= min_order_amount` (if set)
7. Cart contains at least one product from `coupon_products` (if any rows exist)
8. Cart contains at least one product from `coupon_categories` (if any rows exist)
9. `first_order_only = false` OR customer has 0 prior completed orders

## ACL Permission Keys (`config/acl.php`)

```
coupons.show
coupons.create
coupons.update
coupons.destroy
coupons.redemptions.show
```

## API Endpoints

```
// Admin surface
GET              /api/admin/coupons
GET              /api/admin/coupons/{coupon}

// Tenant admin surface
GET|POST         /api/tenant/coupons
GET|PUT|DELETE   /api/tenant/coupons/{coupon}
GET              /api/tenant/coupons/{coupon}/redemptions
GET              /api/tenant/coupons/export
```

## Database Notes

- `UNIQUE(tenant_id, code)` — coupon codes unique per tenant
- Index: `INDEX(tenant_id, is_active, starts_at, ends_at)`
- `used_count` incremented atomically:
  ```sql
  UPDATE coupons SET used_count = used_count + 1
  WHERE id = ? AND (usage_limit_global IS NULL OR used_count < usage_limit_global)
  ```
  If 0 rows updated → limit reached → reject

## Dependencies

`Core`, `Tenant`, `Product`, `Category`
