# Promotion Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Promotion`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `tenant-api.php`, `public-api.php`
**Priority**: P2 - growth and merchandising

## Responsibility

Plans automatic promotions beyond coupon codes: buy X get Y, bundle discounts, tiered spend discounts, free gifts, campaign landing pages, and merchandising placements. Coupon and FlashSale remain specialized modules; Promotion coordinates campaign-level rules when multiple discount surfaces interact.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Promotion` | `promotions` | `tenant_id`, `name`, `type`, `status`, `starts_at`, `ends_at`, `priority` |
| `PromotionRule` | `promotion_rules` | `tenant_id`, `promotion_id`, `condition_type`, `payload_json` |
| `PromotionReward` | `promotion_rewards` | `tenant_id`, `promotion_id`, `reward_type`, `payload_json` |
| `PromotionRedemption` | `promotion_redemptions` | `tenant_id`, `promotion_id`, `user_id`, `order_id`, `discount_amount` |

## Database Tables

### `promotions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `type` | varchar | — |
| `status` | enum(draft, active, ended, cancelled) | default `draft` |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `priority` | integer | default `0` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, status)`

---

### `promotion_rules`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `promotion_id` | bigint unsigned | FK → promotions, cascade |
| `condition_type` | varchar | — |
| `payload_json` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(promotion_id)`

---

### `promotion_rewards`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `promotion_id` | bigint unsigned | FK → promotions, cascade |
| `reward_type` | varchar | — |
| `payload_json` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(promotion_id)`

---

### `promotion_redemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `promotion_id` | bigint unsigned | FK → promotions (no cascade) |
| `user_id` | bigint unsigned | nullable; soft ref (no FK) |
| `order_id` | bigint unsigned | nullable; soft ref (no FK) |
| `discount_amount` | decimal(10,2) | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, promotion_id)`, `INDEX(promotion_id, user_id)`

---

## Rules

- Promotion eligibility is evaluated server-side during cart pricing and checkout.
- Tenant admins cannot create overlapping exclusive promotions with the same priority window.
- Vendor-funded promotions include vendor approval and commission impact rules.
- Coupon, flash sale, loyalty, and promotion stacking is explicit per tenant setting.

## TODOs

- [ ] Define stacking policy: exclusive, combinable, best discount, or priority ordered.
- [ ] Add campaign performance reporting.
- [ ] Add promotion preview endpoint for tenant admins.
