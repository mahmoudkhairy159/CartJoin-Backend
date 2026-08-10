# Promotion Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

## Example Promotion Types

| Type | `condition_type` | `reward_type` |
|---|---|---|
| Buy X Get Y | `min_quantity_of_product` | `free_item` |
| Spend & Save | `min_cart_subtotal` | `percentage_off_cart` |
| Free Gift | `min_cart_subtotal` | `free_gift_item` |
| Category Discount | `category_in_cart` | `percentage_off_category_items` |

## Key Workflows

1. **Evaluation** — `PromotionEvaluatorService::evaluate(CartContext)` runs
   after coupon application and before tax in the Pricing resolution order
   (step 4). It loads all `active` promotions for the tenant ordered by
   `priority`, tests each `PromotionRule` against the cart, and applies the
   first (or all, per stacking policy) matching `PromotionReward`.
2. **Redemption tracking** — on order confirmation, a `PromotionRedemption`
   row is written per applied promotion so per-user/per-promotion usage
   limits (if configured) can be enforced on future carts.
3. **Campaign lifecycle** — tenant admin creates a promotion in `draft`,
   activates it (validated against overlapping exclusive promotions in the
   same window), and it auto-transitions to `ended` via a scheduled job when
   `ends_at` passes.

## API Endpoints (planned)

```
GET|POST        /api/tenant/v1/promotions              tenantPermission:promotions.manage
PUT|DELETE      /api/tenant/v1/promotions/{id}
POST            /api/tenant/v1/promotions/{id}/activate
GET             /api/tenant/v1/promotions/{id}/preview  ?cart_id= — dry-run against a real cart
GET             /api/tenant/v1/promotions/{id}/performance  redemption count, discount total
```

## Rules

- Promotion eligibility is evaluated server-side during cart pricing and checkout.
- Tenant admins cannot create overlapping exclusive promotions with the same priority window.
- Vendor-funded promotions include vendor approval and commission impact rules.
- Coupon, flash sale, loyalty, and promotion stacking is explicit per tenant setting.
- A promotion evaluated at cart time is re-validated at checkout (same rule as Coupon) — a cart-time-eligible promotion is not guaranteed to still apply if cart contents or dates changed.

## Dependencies

`Cart`, `Order`, `Coupon`, `FlashSale`, `Loyalty`, `Product`, `Category`, `Vendor`, `Tenant`.

## TODOs

- [ ] Define stacking policy: exclusive, combinable, best discount, or priority ordered.
- [ ] Add campaign performance reporting.
- [ ] Add promotion preview endpoint for tenant admins.

---

## Promotion — Business Feature Brief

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
