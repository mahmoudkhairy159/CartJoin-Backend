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
| `TenantBranch` | `tenant_branches` | `tenant_id`, `name`, `code`, `status`, `type`, `phone`, `email` |
| `BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `country_id`, `state_id`, `city_id`, `line1`, `latitude`, `longitude` |
| `BranchWorkingHour` | `branch_working_hours` | `tenant_id`, `branch_id`, `day_of_week`, `opens_at`, `closes_at` |
| `BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |

## Business Rules

- Branches always belong to exactly one tenant.
- Inventory locations may map to branches but can also represent internal warehouses.
- Vendor admins can use only branches explicitly assigned to their vendor for the current tenant.
- Branch deactivation blocks new pickup/shipping assignments but preserves historical order data.

## TODOs

- [ ] Separate public pickup branches from internal warehouses.
- [ ] Add branch-level operating hours and holiday closures.
- [ ] Add branch assignment rules for shipment routing and inventory transfer.
