# Phase 1 Data Model: Coupon Module — Implementation

## Schema Changes

| Migration | Change |
|---|---|
| `add_is_stackable_to_coupons_table` | Adds `is_stackable` (boolean, default `false`) to `coupons` |
| `add_status_to_coupon_redemptions_table` (if not already present — verify actual migration first) | Adds `status` (CouponRedemptionStatus enum: `pending`/`confirmed`/`released`) to `coupon_redemptions` |

## Existing Entities (already migrated)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Coupon | `coupons` | `tenant_id`, `code` (unique per tenant), `type`, `value`, `starts_at`/`ends_at`, `usage_limit_global`, `used_count`, `usage_limit_per_user`, `min_order_amount`, `max_discount_amount`, **`is_stackable` (NEW)** | Yes |
| CouponTranslation | `coupon_translations` | `coupon_id`, `locale`, `name`, `description` | Indirectly |
| CouponProduct | `coupon_products` | `coupon_id`, `product_id` | Indirectly |
| CouponCategory | `coupon_categories` | `coupon_id`, `category_id` | Indirectly |
| CouponRedemption | `coupon_redemptions` | `coupon_id`, `user_id`, `order_id`, **`status` (NEW if missing)** | Yes (via `coupon_id`) |

## New Code-Level Components

| Class/Interface | Purpose |
|---|---|
| `CouponServiceInterface` / `CouponService` | CRUD orchestration, code uniqueness enforcement |
| `CouponRepositoryInterface` / `CouponRepository` | Extends `BaseRepository`, tenant-scoped queries |
| `CouponRedemptionRepository` | Usage-count tracking, per-user redemption lookup |
| `CouponPriceResolverInterface` / `CouponPriceResolver` | Single-call full eligibility validation + discount computation, bound in `CouponServiceProvider` |
| `CouponType` enum | `percentage` / `fixed` / `free_shipping`, with standard helper set |
| `CouponRedemptionStatus` enum | `pending` / `confirmed` / `released`, with standard helper set |
| `CouponDiscountResult` DTO | `{eligible: bool, discountAmount: Money, reasonCode: ?string}` — reason codes: `expired`, `not_started`, `usage_limit_reached`, `per_user_limit_reached`, `below_minimum_order`, `product_not_eligible`, `not_stackable` |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Modules/Pricing/App/Services/Stages/CouponStage.php` | Imports `Modules\Coupon\App\Models\Coupon` directly, reads fields ad hoc, no eligibility checks | Depends on `CouponPriceResolverInterface`, passes cart context, receives a complete `CouponDiscountResult` |

## State Transitions

`CouponRedemption.status`: `pending` (order placed) → `confirmed` (payment succeeds) → `released` (payment fails/order cancelled). Only `pending` and `confirmed` count against usage limits; `released` reverts the count.
