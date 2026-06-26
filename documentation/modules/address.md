# Address Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: Shared within `User`, `Order`, `Branch`, and `Vendor`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, `auth:vendor-api`
**Route files**: `user-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - required for checkout, shipping, billing, branches, and tax

## Responsibility

Normalizes addresses for Users, branches, vendor offices, shipping destinations, billing snapshots, tax zones, and fraud/risk checks. Live address books are mutable; order addresses are immutable snapshots.

## Models

Address tables are implemented within their owning modules:

| Model | Table | Module | Key Fields |
|---|---|---|---|
| `UserAddress` | `user_addresses` | User | `tenant_id`, `user_id`, `type`, `phone`, `address`, `city_id`, `state_id`, `country_id`, `postal_code` |
| `BranchAddress` | `branch_addresses` | Tenant | `tenant_id`, `branch_id`, `type`, `label`, `phone`, `address`, `city_id`, `state_id`, `country_id`, `postal_code`, `latitude`, `longitude` |

> `order_addresses` and `vendor_addresses` tables are planned but not yet implemented in migrations. See the Order and Vendor module docs for current snapshot fields on orders and vendors.

## Rules

- User address books are tenant-owned and user-scoped.
- Order addresses are copied at checkout and never mutated after order placement.
- Address validation rules scope area IDs to active reference records.
- Vendor admins can edit only vendor addresses for their vendor.

## TODOs

- [ ] Add default shipping and billing address selection.
- [ ] Add address normalization for phone, postal code, and geocoding.
- [ ] Add address snapshot service for checkout and RMA flows.
