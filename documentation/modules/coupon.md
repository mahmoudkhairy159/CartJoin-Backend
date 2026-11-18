# Coupon Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (spec `042-coupon`) — full Controller→Service→Repository→Model stack across Admin/Tenant/User surfaces, plus the `CouponPriceResolverInterface` contract consumed by Pricing and Cart. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Coupon`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P1 — needed before Cart and Checkout can apply discounts

## Status and type storage

Coupon type stores 1 for percentage, 2 for fixed and 3 for free shipping. The model, list filters, API resources and pricing service continue to use `percentage`, `fixed` and `free_shipping` as wire names.

## Responsibility

Manages tenant-scoped coupon codes: creation, eligibility rule definition,
validity window control, and redemption tracking. `CouponPriceResolverInterface`
is called by the Cart module (on application) and by Pricing's `CouponStage`
(on every quote); `CouponRedemptionServiceInterface::redeem()` is called by the
Order module at checkout.
Coupon eligibility is always re-validated at checkout — never trusted from cart state alone.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Coupon` | `coupons` | `tenant_id`, `code`, `name`, `description`, `type` (percentage\|fixed\|free_shipping), `value`, `min_order_amount`, `max_discount_amount`, `usage_limit_global`, `usage_limit_per_user`, `used_count`, `is_active`, `starts_at`, `ends_at`, `first_order_only`, `is_stackable`, `created_by`, `updated_by` |
| `CouponProduct` | `coupon_products` | `coupon_id`, `product_id` |
| `CouponCategory` | `coupon_categories` | `coupon_id`, `category_id` |
| `CouponRedemption` | `coupon_redemptions` | `coupon_id`, `tenant_id`, `user_id`, `order_id`, `discount_amount`, `status` (pending\|confirmed\|released), `confirmed_at`, `released_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `CouponServiceInterface` | `CouponService` — CRUD, per-tenant code uniqueness, restriction sync, redemption history |
| `CouponPriceResolverInterface` | `CouponPriceResolver` — single-call eligibility + discount computation; consumed by `Pricing\CouponStage` and Cart's port |
| `CouponRedemptionServiceInterface` | `CouponRedemptionService` — pending/confirmed/released lifecycle and usage-count accounting |
| `Cart\CouponEligibilityInterface` | `CartCouponEligibilityService` — Coupon's implementation of Cart's port (Cart declares the port; Coupon ships the binding) |

> The `CouponValidationServiceInterface` named in earlier drafts of this doc was
> never built. Its responsibilities landed on `CouponPriceResolverInterface`
> (validation + discount quote) and `CouponRedemptionServiceInterface`
> (redemption lifecycle) — see `specs/042-coupon/`.

### Key Service Methods — CouponService
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): Coupon`
- `update(Coupon $coupon, array $data): Coupon`
- `delete(Coupon $coupon): bool` — not allowed if redemptions exist
- `getRedemptions(Coupon $coupon): LengthAwarePaginator`

### Key Service Methods — CouponPriceResolver
- `resolveForCart(string $code, CouponCartContext $ctx): CouponDiscountResult` — runs every eligibility check and computes the discount in one call; returns `eligible` + amounts, or a specific `reason` code

### Key Service Methods — CouponRedemptionService
- `redeem(string $code, CouponCartContext $ctx, ?int $orderId): CouponRedemptionResult` — **the entry point order placement must use.** Re-runs full eligibility, then claims a usage slot. Idempotent per `(coupon, order)`
- `recordPending(...)` — lower-level slot claim for an already-validated coupon; skips re-validation, so prefer `redeem()`
- `confirmRedemption` → `confirm(CouponRedemption $r): CouponRedemption` — after payment success; stamps `confirmed_at`
- `releaseRedemption` → `release(CouponRedemption $r): CouponRedemption` — after payment fail / order cancel; stamps `released_at` and reverts `used_count`

> **Checkout re-validation is enforced in code, not by convention.** `redeem()`
> re-runs the full rulebook against the *current* cart inside a transaction
> that locks the coupon row, so a coupon which expired, was deactivated, or
> hit its cap while sitting in a cart cannot discount an order. See
> `Modules/Coupon/tests/Feature/CouponCheckoutRevalidationTest.php`.

## Discount Calculation Rules

| Type | Formula |
|---|---|
| `percentage` | `discount = MIN(subtotal × value/100, max_discount_amount)` |
| `fixed` | `discount = MIN(value, subtotal)` |
| `free_shipping` | `discount = shipping_total` (applied to shipping line only) |

## Eligibility Checks (all must pass)

1. `coupons.tenant_id = tenant('id')`
2. `is_active = true`
3. `starts_at <= NOW() <= ends_at`
4. `used_count < usage_limit_global` (if set)
5. User redemptions < `usage_limit_per_user` (if set)
6. `cart.subtotal >= min_order_amount` (if set)
7. Cart contains at least one product from `coupon_products` (if any rows exist)
8. Cart contains at least one product from `coupon_categories` (if any rows exist)
9. `first_order_only = false` OR user has 0 prior completed orders

## ACL Permission Keys (`config/acl.php`)

```
coupons.show
coupons.create
coupons.update
coupons.destroy
coupons.redemptions.show
coupons.export
```

The same six keys exist in `config/tenant_acl.php` for the Tenant surface.

## API Endpoints

```
// Admin surface (cross-tenant; tenant_id IS body-sourced here)
GET|POST         /api/admin/v1/coupons
GET|PUT|DELETE   /api/admin/v1/coupons/{id}
GET              /api/admin/v1/coupons/{id}/redemptions
GET              /api/admin/v1/coupons/export             (throttled 10/min)

// Tenant admin surface (tenant resolved from the guard, never the body)
GET|POST         /api/tenant/v1/coupons
GET|PUT|DELETE   /api/tenant/v1/coupons/{id}
GET              /api/tenant/v1/coupons/{id}/redemptions
GET              /api/tenant/v1/coupons/export            (throttled 10/min)

// Customer surface — validate a code against a cart, throttled 20/min
POST             /api/user/v1/coupons/apply
```

`POST /coupons/apply` always returns 200 with a verdict body; an ineligible
coupon is `{"eligible": false, "reason_code": "expired", ...}`, never an error
status. The endpoint quotes only — redemption happens at order placement and
re-runs the full eligibility check.

## Database Tables

### `coupons`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `code` | varchar | — |
| `type` | unsigned tinyint | 1 percentage (default), 2 fixed, 3 free_shipping |
| `value` | decimal(10,2) | default `0` |
| `min_order_amount` | decimal(10,2) | nullable |
| `max_discount_amount` | decimal(10,2) | nullable |
| `usage_limit_global` | integer | nullable |
| `usage_limit_per_user` | integer | nullable |
| `used_count` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `first_order_only` | tinyint unsigned | default `0` |
| `is_stackable` | tinyint unsigned | default `1` — may this coupon combine with other discounts? Read by `Pricing\CouponStage` via `CouponPriceResolverInterface` (added by spec `042-coupon`, REQ-042-006) |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) — stamped by `TracksUserActionsTrait` |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) — stamped on every edit |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, code)`. Indexes: `INDEX(tenant_id, is_active)`

---

### `coupon_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `coupon_id` | bigint unsigned | FK → coupons, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `slug` | varchar | index |
| `description` | text | nullable |

Unique: `(coupon_id, locale, slug)`

---

### `coupon_products`

| Column | Type | Notes |
|---|---|---|
| `coupon_id` | bigint unsigned | PK (composite); FK → coupons, cascade |
| `product_id` | bigint unsigned | PK (composite) |

Primary key: `(coupon_id, product_id)`

---

### `coupon_categories`

| Column | Type | Notes |
|---|---|---|
| `coupon_id` | bigint unsigned | PK (composite); FK → coupons, cascade |
| `category_id` | bigint unsigned | PK (composite) |

Primary key: `(coupon_id, category_id)`

---

### `coupon_redemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `coupon_id` | bigint unsigned | FK → coupons, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | nullable |
| `order_id` | bigint unsigned | nullable |
| `discount_amount` | decimal(10,2) | default `0` |
| `status` | varchar(20) | default `pending` — `pending` \| `confirmed` \| `released` (added by spec `042-coupon`, REQ-042-004) |
| `confirmed_at` | timestamp | nullable — when the redemption became permanent |
| `released_at` | timestamp | nullable — when the slot was given back |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(coupon_id, user_id)`, `INDEX(tenant_id, order_id)`, `INDEX(coupon_id, user_id, status)`.
Unique: `(coupon_id, order_id)` — makes a retried order placement idempotent instead of claiming a second usage slot. NULL `order_id` rows are exempt (SQL treats NULLs as distinct), which cart-stage redemptions rely on.

## Dependencies

`Core`, `Tenant`, `Product`, `Category`

---

## Coupon — Business Feature Brief

### Problem & outcome

Tenants need promotions they control; buyers need codes that work exactly as advertised; the platform needs abuse resistance. Outcome: tenant-scoped coupon codes with an eligibility engine (window, min subtotal, usage caps, audience, product/category/vendor scope), applied at cart and **re-validated at checkout** — the invariant that kills stale-coupon exploits.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Coupon CRUD, usage reports | Own tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) vendor-funded coupons limited to own products | Own vendor + current tenant |
| User | `auth:user-api` | Apply/remove code on own cart | Own cart |
| Platform Admin | `auth:admin-api` | Cross-tenant abuse view | All tenants |

### User stories (MVP)

- As a **tenant admin**, I want per-user and global usage caps, so that a leaked code can't nuke my margin.
  - Acceptance: redemption counting is atomic (`UPDATE ... WHERE used_count < max_uses`), no over-redemption under concurrency.
- As a **buyer**, I want a clear reason when a code fails (expired, min subtotal, already used), so that I'm not guessing.
  - Acceptance: eligibility engine returns a machine-readable reason code; codes are per-tenant unique — the same string on another tenant is a different coupon.
- As a **tenant admin**, I want checkout re-validation, so that a coupon that expired while sitting in a cart never discounts an order.
  - Acceptance: placement re-runs full eligibility; failure blocks placement with the reason, not silent price change.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — MVP coupons are tenant-funded and can scope to vendor(s); the discount allocation across vendor sub-orders must be defined for Commission math (proportional by line subtotal — confirm).
- **Vendor on multiple tenants** — Phase 2 vendor coupons exist per workspace; no cross-tenant codes.

### Notifications & audit

Audit: every redemption (order, user, amount), cap exhaustion, manual deactivation. Optional tenant-admin alert at 90% global cap.

### KPIs / reports

Redemption rate, discount cost per coupon, incremental-revenue proxy, failure-reason distribution.

### Risks & edge cases

Stacking with flash sales/promotions (explicit stacking matrix per tenant); refund of a couponed order (recompute or freeze discount allocation — freeze recommended); brute-force code guessing (rate-limit apply endpoint, high-entropy codes).

### Open decisions

1. Discount allocation formula across vendor sub-orders (needed by Commission/Refund). **Still open** — Coupon computes a single cart-level discount; per-vendor allocation is Commission's (057) concern.
2. Free-shipping coupons: implemented in Coupon or as a Shipping-rate adjustment? **Resolved — implemented in Coupon.** `CouponDiscountResult` carries `shippingDiscountAmount` separately from `discountAmount`, so a free-shipping coupon zeroes the shipping line without touching the goods subtotal, and no Shipping-side rule is needed.

## Tenancy Ownership (Feature 077)

Coupons and redemptions are `T`; product/category links and translations are `P→T`/pivot.
