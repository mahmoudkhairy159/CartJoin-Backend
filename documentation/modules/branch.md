# Branch Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tenant\App\Branch`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - required for inventory, pickup, shipping origins, and operations

## Responsibility

Represents tenant physical locations such as stores, warehouses, pickup counters, and fulfillment branches. Branches are tenant-owned and can optionally be exposed to vendor admins when inventory or fulfillment is delegated by tenant-vendor policy.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `TenantBranch` | `tenant_branches` | `tenant_id`, `phone`, `email`, `created_by_id/type`, `updated_by_id/type` (physical address is a 1:1 `BranchAddress`) |
| `TenantBranchTranslation` | `tenant_branch_translations` | `tenant_branch_id`, `locale`, `name`, `slug` |
| `BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `type`, `label`, `phone`, `address`, `city_id`, `state_id`, `country_id`, `postal_code`, `latitude`, `longitude` |
| `BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |

## Database Tables

### `tenant_branches`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `phone` | varchar | nullable |
| `email` | varchar | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

> Physical address (`address`, `latitude`, `longitude`, …) lives in the
> `branch_addresses` table, joined 1:1 on `branch_id`. See below.

---

### `tenant_branch_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_branch_id` | bigint unsigned | FK → tenant_branches, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | nullable |
| `slug` | varchar | nullable |

Unique: `(tenant_branch_id, locale)`

---

### `branch_addresses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `branch_id` | bigint unsigned | FK → tenant_branches, cascade |
| `type` | tinyint | `BranchAddressType` enum; default `STORE` |
| `label` | varchar | nullable |
| `phone` | varchar | nullable |
| `address` | varchar | — |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `city_id` | bigint unsigned | nullable; soft ref (no FK) |
| `state_id` | bigint unsigned | nullable; soft ref (no FK) |
| `country_id` | bigint unsigned | nullable; soft ref (no FK) |
| `postal_code` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, branch_id)`, `UNIQUE(branch_id)`, `INDEX(city_id)`, `INDEX(state_id)`, `INDEX(country_id)`. The `UNIQUE(branch_id)` enforces the 1:1 relation with `tenant_branches`.

---

### `branch_vendor_access`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `branch_id` | bigint unsigned | FK → tenant_branches, cascade |
| `vendor_id` | bigint unsigned | soft ref (no FK) |
| `can_stock` | tinyint unsigned | default `0` |
| `can_fulfill` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, branch_id, vendor_id)`. Indexes: `INDEX(tenant_id, vendor_id)`

---

## Key Workflows

1. **Tenant provisioning** — tenant admin creates one or more branches with
   a `BranchAddress`; the first branch created can be flagged as the
   tenant's default fulfillment origin for shipping-rate calculation.
2. **Vendor delegation** — tenant admin grants a vendor `can_stock` and/or
   `can_fulfill` on a specific branch via `BranchVendorAccess`; the vendor
   admin then sees that branch as a valid inventory location / shipment
   origin in their own surfaces.
3. **Deactivation** — deactivating a branch blocks new inventory
   assignments and new shipment-origin selection, but existing inventory
   balances and historical orders keep their `branch_id` reference intact.

## API Endpoints (planned)

```
GET|POST        /api/tenant/v1/branches                    tenantPermission:branches.manage
PUT|DELETE      /api/tenant/v1/branches/{id}
POST            /api/tenant/v1/branches/{id}/vendor-access   { vendor_id, can_stock, can_fulfill }
GET             /api/vendor/v1/branches                      vendor's accessible branches for current tenant only
GET             /api/admin/v1/branches                       permission:branches.show — cross-tenant view
```

## Business Rules

- Branches always belong to exactly one tenant.
- Inventory locations may map to branches but can also represent internal warehouses.
- Vendor admins can use only branches explicitly assigned to their vendor for the current tenant.
- Branch deactivation blocks new pickup/shipping assignments but preserves historical order data.
- `branch_addresses.UNIQUE(branch_id)` enforces exactly one address per branch — multi-address branches are not modeled (use separate branch rows instead).

## Dependencies

`Tenant`, `Area` (city/state/country reference), `Vendor`, `Inventory`, `Shipping`.

## TODOs

- [ ] Separate public pickup branches from internal warehouses.
- [ ] Add branch-level operating hours and holiday closures.
- [ ] Add branch assignment rules for shipment routing and inventory transfer.
