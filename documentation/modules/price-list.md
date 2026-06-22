# PriceList Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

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
| `PriceListItem` | `price_list_items` | `price_list_id`, `variant_id`, `price` (decimal 10,2) |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PriceListServiceInterface` | `PriceListService` |

### Key Service Methods
- `resolvePrice(int $variantId, ?User $user, int $tenantId): ?float` — returns override price or null
- `getGroupForUser(User $user, int $tenantId): ?UserGroup`
- `createGroup(array $data): UserGroup`
- `addMembers(UserGroup $group, array $userIds): void`
- `syncPriceListItems(PriceList $list, array $items): void` — bulk set prices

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
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(price_list_id, variant_id)`. Indexes: `INDEX(variant_id)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Product`
