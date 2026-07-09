# API Contracts: Coupon Module — Implementation

## Admin surface (`api/admin/v1/coupon/coupons`)

| Route | Method | Description |
|---|---|---|
| `/coupon/coupons` | GET | List coupons across all tenants, filterable |
| `/coupon/coupons` | POST | Create a coupon (any tenant, `tenant_id` body-sourced — sanctioned Admin exception) |
| `/coupon/coupons/{id}` | GET/PUT/DELETE | Show/update/delete |
| `/coupon/coupons/{id}/redemptions` | GET | View redemption history |

## Tenant surface (`api/tenant/v1/coupon/coupons`)

| Route | Method | Description |
|---|---|---|
| `/coupon/coupons` | GET/POST | List/create for own tenant (`tenant_id` resolved from guard) |
| `/coupon/coupons/{id}` | GET/PUT/DELETE | Own-tenant scoped |
| `/coupon/coupons/{id}/redemptions` | GET | Own-tenant redemption history |

## User surface (`api/user/v1/coupon/...`)

| Route | Method | Description |
|---|---|---|
| `/coupon/apply` | POST | Validate a coupon code against the current cart context; returns `CouponDiscountResult` (eligible + discount amount, or reason code) |

## Internal contract (no HTTP surface)

| Interface | Method | Consumer |
|---|---|---|
| `CouponPriceResolverInterface` | `resolve(string $code, int $tenantId, ?int $userId, array $cartLineItems, Money $subtotal, Money $shippingTotal): CouponDiscountResult` | `Modules/Pricing`'s `CouponStage` |

## Response shape

`CouponResource` fields: `id`, `tenant_id`, `code`, `type`, `value`, `starts_at`, `ends_at`, `usage_limit_global`, `used_count`, `usage_limit_per_user`, `min_order_amount`, `max_discount_amount`, `is_stackable`, `translations`, product/category restriction summaries.
