# Branch Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tenant\App\Branch`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `public-api.php`
**Priority**: P1 - required for inventory, pickup, shipping origins, and operations

## Responsibility

Represents tenant physical locations such as stores, warehouses, pickup counters, and fulfillment branches. Branches are tenant-owned and can optionally be exposed to vendor admins when inventory or fulfillment is delegated by tenant-vendor policy.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `TenantBranch` | `tenant_branches` | `tenant_id`, `address`, `latitude`, `longitude`, `phone`, `email`, `created_by_id/type`, `updated_by_id/type` |
| `TenantBranchTranslation` | `tenant_branch_translations` | `tenant_branch_id`, `locale`, `name`, `slug` |
| `BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `country_id`, `state_id`, `city_id`, `line1`, `line2`, `postal_code`, `latitude`, `longitude` |
| `BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |

## Database Tables

### `tenant_branches`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `address` | text | nullable |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `phone` | varchar | nullable |
| `email` | varchar | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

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
| `country_id` | bigint unsigned | nullable; soft ref (no FK) |
| `state_id` | bigint unsigned | nullable; soft ref (no FK) |
| `city_id` | bigint unsigned | nullable; soft ref (no FK) |
| `line1` | varchar | nullable |
| `line2` | varchar | nullable |
| `postal_code` | varchar | nullable |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, branch_id)`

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

## Business Rules

- Branches always belong to exactly one tenant.
- Inventory locations may map to branches but can also represent internal warehouses.
- Vendor admins can use only branches explicitly assigned to their vendor for the current tenant.
- Branch deactivation blocks new pickup/shipping assignments but preserves historical order data.

## TODOs

- [ ] Separate public pickup branches from internal warehouses.
- [ ] Add branch-level operating hours and holiday closures.
- [ ] Add branch assignment rules for shipment routing and inventory transfer.
