# PriceList Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\PriceList`
**Guards**: `auth:admin`, `auth:tenant-admin`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — required for B2B / wholesale stores

## Responsibility

Manages customer groups and group-specific price lists. Enables B2B pricing
(wholesale, distributor, VIP) where specific customer segments see different
prices than the general public. Price lists are applied as the second step
in the price resolution chain.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CustomerGroup` | `customer_groups` | `tenant_id`, `name`, `description`, `is_default` (bool) |
| `CustomerGroupMember` | `customer_group_members` | `customer_group_id`, `user_id` |
| `PriceList` | `price_lists` | `tenant_id`, `customer_group_id`, `name`, `currency`, `is_active`, `valid_from`, `valid_to` |
| `PriceListItem` | `price_list_items` | `price_list_id`, `variant_id`, `price` (decimal 10,2) |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PriceListServiceInterface` | `PriceListService` |

### Key Service Methods
- `resolvePrice(int $variantId, ?User $user, int $tenantId): ?float` — returns override price or null
- `getGroupForUser(User $user, int $tenantId): ?CustomerGroup`
- `createGroup(array $data): CustomerGroup`
- `addMembers(CustomerGroup $group, array $userIds): void`
- `syncPriceListItems(PriceList $list, array $items): void` — bulk set prices

## Price Resolution Integration

Position in the chain:
```
1. Active flash sale
2. Price list for customer's group   ← THIS MODULE
3. Bulk pricing tier
4. Regular product_variants.price
```

`PriceListService::resolvePrice()` is called by `FlashSalePriceResolver`
as step 2 when no flash sale applies.

## ACL Permission Keys (`config/acl.php`)

```
customer_groups.show
customer_groups.create
customer_groups.update
customer_groups.destroy
customer_groups.manage_members
price_lists.show
price_lists.create
price_lists.update
price_lists.destroy
price_lists.manage_items
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/customer-groups
GET|PUT|DELETE   /api/tenant/customer-groups/{group}
POST             /api/tenant/customer-groups/{group}/members    { user_ids[] }
DELETE           /api/tenant/customer-groups/{group}/members/{user}
GET              /api/tenant/customer-groups/{group}/members

GET|POST         /api/tenant/price-lists
GET|PUT|DELETE   /api/tenant/price-lists/{list}
GET              /api/tenant/price-lists/{list}/items
POST             /api/tenant/price-lists/{list}/items           (bulk upsert)
DELETE           /api/tenant/price-lists/{list}/items/{item}

// Admin surface
GET              /api/admin/customer-groups
```

## Database Notes

- Index: `INDEX(tenant_id)` on `customer_groups`
- `PRIMARY KEY(customer_group_id, user_id)` on `customer_group_members`
- Index: `INDEX(price_list_id, variant_id)` on `price_list_items`
- Index: `INDEX(tenant_id, customer_group_id, is_active)` on `price_lists`

## Dependencies

`Core`, `Tenant`, `User`, `Product`
