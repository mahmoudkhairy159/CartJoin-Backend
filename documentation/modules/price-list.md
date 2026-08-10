# PriceList Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (Feature 074, 2026-08-07) — full Admin/Tenant CRUD
> stack for user groups, membership, price lists, and items; the
> `PriceListResolverInterface` is fixed (the `currency`/`currency_id` SQL
> error and the always-null `userGroupId` gap from the `036` audit are closed),
> `min_quantity` gating is enforced, and resolution is wired through
> `BasePriceStage` via `$ctx->userId`. Resolved-price responses expose no list
> or group identifiers. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\PriceList`
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — required for B2B / wholesale stores

## Responsibility

Manages user groups and group-specific price lists. Enables B2B pricing
(wholesale, distributor, VIP) where specific user segments see different
prices than the general public. Price lists are applied as the second step
in the price resolution chain.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `UserGroup` | `user_groups` | `tenant_id`, `name`, `description`, `is_default` (unsignedTinyInteger) |
| `UserGroupMember` | `user_group_members` | `user_group_id`, `user_id` |
| `PriceList` | `price_lists` | `tenant_id`, `user_group_id`, `name`, `currency_id` (FK→currencies), `is_active`, `valid_from`, `valid_to` |
| `PriceListItem` | `price_list_items` | `price_list_id`, `variant_id`, `price` (decimal 10,2), `min_quantity` (unsigned int, default 1) |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PriceListServiceInterface` | `PriceListService` |

### Key Service Methods
- `PriceListResolverInterface::resolve(int $variantId, int $tenantId, string $currency, ?int $userId, int $quantity, \DateTimeInterface $evaluatedAt): ?PriceListPrice` — resolves the user's group membership internally and returns the active, in-window, min-quantity-eligible override price, or null
- `UserGroupServiceInterface::getGroupIdsForUser(int $userId, int $tenantId): int[]`
- `UserGroupServiceInterface::addMembers(int $groupId, array $userIds): void`
- `PriceListServiceInterface::syncItems(int $priceListId, array $items): void` — bulk upsert on `(price_list_id, variant_id)`

> Resolution lives in `Modules\Pricing\App\Services\Stages\BasePriceStage`
> (the first base-price candidate), NOT a separate stage. Feature 074 closed
> the `currency`/`currency_id` SQL defect and the always-null `userGroupId`
> gap documented by the `036-pricing-audit`.

## Price Resolution Integration

Position in the chain:
```
1. Active flash sale
2. Price list for user's group   ← THIS MODULE
3. Bulk pricing tier
4. Regular product_variants.price
```

`PriceListService::resolvePrice()` is called by `FlashSalePriceResolver`
as step 2 when no flash sale applies.

## ACL Permission Keys (`config/acl.php`)

```
user_groups.show
user_groups.create
user_groups.update
user_groups.destroy
user_groups.manage_members
price_lists.show
price_lists.create
price_lists.update
price_lists.destroy
price_lists.manage_items
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/user-groups
GET|PUT|DELETE   /api/tenant/user-groups/{group}
POST             /api/tenant/user-groups/{group}/members    { user_ids[] }
DELETE           /api/tenant/user-groups/{group}/members/{user}
GET              /api/tenant/user-groups/{group}/members

GET|POST         /api/tenant/price-lists
GET|PUT|DELETE   /api/tenant/price-lists/{list}
GET              /api/tenant/price-lists/{list}/items
POST             /api/tenant/price-lists/{list}/items           (bulk upsert)
DELETE           /api/tenant/price-lists/{list}/items/{item}

// Admin surface
GET              /api/admin/user-groups
```

## Database Tables

### `user_groups`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `description` | text | nullable |
| `is_default` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `user_group_members`

| Column | Type | Notes |
|---|---|---|
| `user_group_id` | bigint unsigned | PK (composite) |
| `user_id` | bigint unsigned | PK (composite) |

Primary key: `(user_group_id, user_id)`. FK: `user_group_id → user_groups`. Indexes: `INDEX(user_id)`

---

### `price_lists`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_group_id` | bigint unsigned | nullable; FK → user_groups, set null |
| `name` | varchar | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `is_active` | tinyint unsigned | default `1` |
| `valid_from` | date | nullable |
| `valid_to` | date | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, user_group_id, is_active)`

---

### `price_list_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `price_list_id` | bigint unsigned | FK → price_lists, cascade |
| `variant_id` | bigint unsigned | — |
| `price` | decimal(10,2) | — |
| `min_quantity` | unsigned integer, nullable, default 1 | Added by Feature 074 — the cart-line quantity threshold an override requires (NULL treated as 1) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(price_list_id, variant_id)`. Indexes: `INDEX(variant_id)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Product`

---

## PriceList — Business Feature Brief

### Problem & outcome

Segmented pricing — wholesale tiers, member prices, B2B contracts — beyond the single regular price. Outcome: tenant-scoped price lists (audience: user group/segment; validity window; currency) whose entries override base price in the PriceResolver at the "price list" priority (below flash sale).

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | List CRUD, entries, audience assignment | Own tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) vendor price lists on own products (e.g. their wholesale) | Own vendor + current tenant |
| User | — | Sees only the resolved price for their segment | — |

**MVP stories:** tenant defines "Wholesale −20%, min qty 10" for the `wholesale` group — acceptance: only authenticated group members resolve it; `min_quantity` honored per line; overlapping lists resolve by priority with a recorded winner; expired lists drop out without cache staleness.

**Marketplace scenarios:** tenant lists can cover vendor products (marketplace-wide member pricing) — vendor consent flag per tenant policy since it affects their gross.

**KPIs / risks / open decisions:** revenue share by list, override depth. Risks: forgotten expired-list caching, segment leakage (never expose which list won to the client). Open: quantity-break tiers inside one entry vs separate entries? who funds tenant-wide discounts on vendor items?

## Tenancy Ownership (Feature 077)

Price lists and user groups are `T`; list items and group-member links are `P→T`/pivot.
