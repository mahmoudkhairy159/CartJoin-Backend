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

## Planned Tables

| Model | Table | Key Fields |
|---|---|---|
| `OrderAddress` | `order_addresses` | `tenant_id`, `order_id`, `type` (`shipping`/`billing`), full address snapshot fields (no FK back to `user_addresses` — immutable copy) |
| `VendorAddress` | `vendor_addresses` | `vendor_id`, `type` (`office`/`warehouse`/`returns`), full address fields — implemented in the Vendor module today (see [vendor.md](vendor.md)) |

## Key Workflows

1. **Manage address book** — a User creates/updates/deletes `UserAddress`
   rows and marks one `is_default_shipping` / `is_default_billing`.
2. **Checkout snapshot** — at order placement, `AddressSnapshotService::snapshot()`
   copies the selected `UserAddress` (or a one-off checkout address) into an
   immutable `OrderAddress` row keyed to the order; later edits to the user's
   address book never affect placed orders.
3. **RMA / return snapshot** — the Return module reuses the same snapshot
   service to record a pickup/return address at request time.
4. **Branch / vendor addresses** — managed directly by their owning module
   (`Tenant` for branches, `Vendor` for vendor offices) using the same shared
   `AddressFields` form-request trait so validation stays consistent.

## API Endpoints (planned)

```
GET|POST        /api/user/v1/addresses                    auth:user-api
GET|PUT|DELETE  /api/user/v1/addresses/{id}                auth:user-api
PATCH           /api/user/v1/addresses/{id}/set-default    auth:user-api  { type: shipping|billing }
```

Branch and vendor address endpoints live under their owning modules'
route files (`Tenant`, `Vendor`), not under a standalone Address surface.

## Rules

- User address books are tenant-owned and user-scoped.
- Order addresses are copied at checkout and never mutated after order placement.
- Address validation rules scope area IDs (`country_id`/`state_id`/`city_id`) to active reference records from the Area module.
- Vendor admins can edit only vendor addresses for their vendor.
- Deleting a `UserAddress` referenced only by past orders is safe (the order keeps its own `OrderAddress` snapshot) but deleting the currently-selected default address requires the client to pick a new default first.
- Phone numbers on addresses follow the same `PhoneNormalizer` used by Auth, stored E.164-normalized.

## Dependencies

`Area` (country/state/city reference data), `User`, `Order`, `Tenant` (branches), `Vendor`.

## TODOs

- [ ] Add default shipping and billing address selection.
- [ ] Add address normalization for phone, postal code, and geocoding.
- [ ] Add address snapshot service for checkout and RMA flows.
- [ ] Decide whether a shared `AddressFields` trait/form-request is worth extracting now vs. duplicating per module.
