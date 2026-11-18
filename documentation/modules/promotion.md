# Promotion Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented tenant CRUD, activation, product targeting and line discounts. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Promotion`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `tenant-api.php`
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
| `status` | unsigned tinyint (1 draft, 2 active, 3 ended, 4 cancelled) | default `draft` |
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
| `condition_type` | varchar | API spelling |
| `condition_kind` | unsigned tinyint | Product 1, cart threshold 2, category 3, custom 255 |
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
| `reward_type` | varchar | API spelling |
| `reward_kind` | unsigned tinyint | Percentage 1, fixed 2, shipping 3, custom 255 |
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

## Rule and reward contracts

The tenant API preserves the submitted type strings and payload JSON. The database stores a matching numeric discriminator. Null discriminators from older writers are resolved from the original strings.

| Type | Payload | Effect on a product line |
| --- | --- | --- |
| `product` | Positive `product_id` or list `product_ids` | Matches any listed product |
| `category_in` | Positive IDs in `categories` | Stored, requires category context |
| `cart_total_above` | Positive `threshold` or `amount` | Stored, requires basket context |
| `percentage`, `percentage_off` | `value` or `percent`, greater than zero and at most 100 | Reduces running gross |
| `fixed`, `fixed_amount_off`, `fixed_off` | Positive `amount` or `value`, optionally `currency` | Capped at the available gross in matching currency |
| `free_shipping` or custom names | Existing payload | No line price adjustment |

Price resolution selects the highest priority active promotion in its time window and breaks ties by newest ID. A line can qualify when there are no rules or its product matches one of the product rules. Cart, category and unknown conditions make the promotion ineligible for a line quote. The first reward by ID controls the adjustment. Values allow up to two decimal places.

## Tenant endpoints

`/api/tenant/v1/promotions` supports listing, detail, creation, update and deletion with tenant permissions. Create a draft, then submit `POST /api/tenant/v1/promotions/{id}/activate` to validate overlap and activate it. The server checks the active window again when quoting.

## Dependencies

`Cart`, `Order`, `Coupon`, `FlashSale`, `Loyalty`, `Product`, `Category`, `Vendor`, `Tenant`.

## TODOs

- [ ] Define stacking policy: exclusive, combinable, best discount, or priority ordered.
- [ ] Add campaign performance reporting.
- [ ] Add promotion preview endpoint for tenant admins.

---

## Roadmap business feature brief

### Problem & outcome

Codeless, rule-based discounts (BOGO, spend-X-get-Y, category %-off) that apply automatically — distinct from Coupon (code-gated) and FlashSale (time-boxed price override). Outcome: a tenant-scoped rules engine slotting into the PriceResolver pipeline with explicit stacking policy.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Rule CRUD, priority, stacking config | Own tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) vendor-funded promos on own products | Own vendor + current tenant |
| User | public | Sees applied adjustments, never the rule internals | One tenant |

**MVP stories:** tenant creates "10% off Electronics over $100" with schedule — acceptance: applies in cart automatically, shows a labeled discount line, and re-validates at checkout. Priority + stacking matrix decides conflicts with coupons/flash sales deterministically.

**Marketplace scenarios:** tenant-funded promos may span vendors (allocation to vendor lines must be recorded for Commission); vendor-funded (Phase 2) restricted to own lines.

**KPIs / risks / open decisions:** discount cost per rule, uplift; rule-combinatorics performance (compile rules to indexed conditions); silent margin erosion (spend caps per rule). Open: is a generic condition DSL worth it in v1, or 3–4 hardcoded rule types?

## Tenancy Ownership (Feature 077)

Promotions, rules, rewards, and redemptions are `T`.
