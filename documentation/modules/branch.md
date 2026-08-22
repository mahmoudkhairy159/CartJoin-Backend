# Branch (Tenant Branches)

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** **Active** — implemented inside the [Tenant module](tenant.md), not as a separate module. This document is the business-feature brief for the branch sub-domain; `tenant.md` is the canonical source for tables, routes, and the resource contract.

**Implementing module**: [`Modules/Tenant`](tenant.md)
**Models namespace**: `Modules\Tenant\App\Models`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api` (vendor delegation is modeled via `branch_vendor_access`, see below)
**Route prefix**: `tenant-branches` (not `branches`) — see [Endpoints](#api-endpoints)
**Priority**: P1 — required for inventory, pickup, shipping origins, and operations

## Responsibility

Represents tenant physical locations such as stores, warehouses, pickup counters,
and fulfillment branches. Branches are tenant-owned and can optionally be exposed
to vendor admins when inventory or fulfillment is delegated by tenant-vendor policy.

> Branch is a **sub-domain of Tenant**, not a standalone module. There is no
> `Modules/Branch/`; all code lives under `Modules/Tenant` and is exposed
> through the Tenant module's controllers, routes, and resources.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Modules\Tenant\App\Models\TenantBranch` | `tenant_branches` | `tenant_id`, `phone`, `email`, `created_by_id/type`, `updated_by_id/type` (physical address is a 1:1 `BranchAddress`) |
| `Modules\Tenant\App\Models\TenantBranchTranslation` | `tenant_branch_translations` | `tenant_branch_id`, `locale`, `name`, `slug` |
| `Modules\Tenant\App\Models\BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `type`, `phone`, `city_id`, `state_id`, `country_id`, `postal_code`, `latitude`, `longitude`; **translatable** `address` only |
| `Modules\Tenant\App\Models\BranchAddressTranslation` | `branch_address_translations` | `branch_address_id`, `locale`, `address` |
| `Modules\Tenant\App\Models\BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |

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
| `phone` | varchar | nullable |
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

> **Translatable.** `address` is **not** a column on this table — it lives in
> `branch_address_translations`, one row per locale. Reads resolve it for the
> request locale via Astrotomic; writes accept it nested under a locale key
> (`address.en.address`). The former `label` column was removed.
>
> Relations: `city()`, `state()`, `country()` (Area soft refs). List/show
> endpoints eager-load `address.city`, `address.state`, `address.country`.
---

### `branch_address_translations`

Per-locale text for a branch address. Only `address` is language-dependent.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `branch_address_id` | bigint unsigned | FK → branch_addresses, cascade |
| `locale` | varchar | index |
| `address` | varchar(5000) | nullable |

Unique: `(branch_address_id, locale)`. No timestamps.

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

## API Endpoints

Branch endpoints are served by the Tenant module under the `tenant-branches`
resource. The full route list (admin/tenant/user) and request/response contracts
are in [tenant.md](tenant.md). Summary:

```
# Admin (auth:admin-api) — cross-tenant view + moderation
GET    /api/admin/v1/tenant-branches                      index
GET    /api/admin/v1/tenant-branches/list-dropdown        dropdown
GET    /api/admin/v1/tenant-branches/tenant/{tenantId}    getByTenantId
GET    /api/admin/v1/tenant-branches/{id}                 show
POST   /api/admin/v1/tenant-branches                      store
PUT    /api/admin/v1/tenant-branches/{id}                 update
DELETE /api/admin/v1/tenant-branches/{id}                 destroy
POST   /api/admin/v1/tenant-branches/export|import|import/validate

# Tenant (auth:tenant-api) — own-tenant only
GET    /api/tenant/v1/tenant-branches                     index (own tenant)
GET    /api/tenant/v1/tenant-branches/{id}                show
POST   /api/tenant/v1/tenant-branches                     store
PUT    /api/tenant/v1/tenant-branches/{id}                update
DELETE /api/tenant/v1/tenant-branches/{id}                destroy

# User (auth:user-api) — public storefront read, tenant_id/code required (REQ-027-003)
GET    /api/user/v1/tenant-branches?tenant_id={id}|&code={code}      storefront branch list
GET    /api/user/v1/tenant-branches/{id}?tenant_id={id}|&code={code} branch detail (cross-tenant → 404)
```

> A `getByTenantId` route (`GET .../tenant-branches/tenant/{tenantId}`) used
> to exist on both the tenant and user guards; it was removed in a post-027
> review because the tenant-guard variant took the tenant id from the URL
> with no check against the caller's own tenant (a cross-tenant leak) and
> the user-guard variant duplicated `index()` without its validation. Admin
> keeps `getByTenantId` — cross-tenant browsing is an intended Platform Admin
> capability.

> **Vendor delegation (planned surface).** Vendor-facing access is governed by
> `branch_vendor_access` (per-branch `can_stock` / `can_fulfill` grants). The
> vendor-facing `tenant-branches` surface under `auth:vendor-api` is planned —
> see [Key Workflows](#key-workflows) and the business brief below.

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

## Business Rules

- Branches always belong to exactly one tenant.
- `tenant_id` is taken from resolved tenant context, never from the request body. Wrong-tenant branch access returns **404, not 403**.
- Inventory locations may map to branches but can also represent internal warehouses.
- Vendor admins can use only branches explicitly assigned to their vendor for the current tenant.
- Branch deactivation blocks new pickup/shipping assignments but preserves historical order data.
- `branch_addresses.UNIQUE(branch_id)` enforces exactly one address per branch — multi-address branches are not modeled (use separate branch rows instead).

## Dependencies

`Tenant` (implementing module), `Area` (city/state/country reference), `Vendor`, `Inventory`, `Shipping`.

## TODOs

- [ ] Vendor-facing `auth:vendor-api` surface for `tenant-branches` (read granted branches only, dual-scoped by `vendor_id` + `tenant_id`).
- [ ] Separate public pickup branches from internal warehouses.
- [ ] Add branch-level operating hours and holiday closures.
- [ ] Add branch assignment rules for shipment routing and inventory transfer.

---

## Branch — Business Feature Brief

### Problem & outcome

Tenants operate from physical locations (stores, warehouses, pickup counters).
Inventory, shipping origins, and vendor fulfillment delegation all need a
branch to hang off. Outcome: every tenant can model its locations, designate
fulfillment origins, and selectively delegate stock/fulfillment rights to
vendors per branch.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Platform Admin | `auth:admin-api` | Cross-tenant branch view, moderation | All tenants |
| Tenant Admin | `auth:tenant-api` | Branch CRUD, vendor access grants, default-origin selection | Own tenant |
| Vendor Admin | `auth:vendor-api` | Read branches granted via `branch_vendor_access`; select as inventory location / shipment origin | Own vendor + current tenant, granted branches only |
| User | `auth:user-api` | Read public pickup branches (already live via public tenant-branch routes) | Active branches of one tenant |

### User stories (MVP)

- As a **tenant admin**, I want to grant a vendor `can_stock`/`can_fulfill` on one branch, so that marketplace vendors can use my locations without seeing the rest.
  - Acceptance: vendor sees only granted branches; revoking access blocks *new* assignments but preserves historical `branch_id` references; wrong-tenant branch access → **404**.
- As a **vendor admin**, I want to pick a granted branch as the origin of a shipment, so that shipping rates compute from the right location.
  - Acceptance: only branches with `can_fulfill = 1` for my vendor in the current tenant workspace are selectable (dual scope enforced).
- As a **tenant admin**, I want to deactivate a branch, so that closed locations stop taking assignments without corrupting history.

### Marketplace-specific scenarios

- **Single-seller tenant** — branches used purely for inventory locations and pickup points; `branch_vendor_access` stays empty.
- **Multi-vendor tenant** — tenant delegates fulfillment: e.g. central warehouse grants `can_stock` to 12 vendors; each vendor's stock rows are dual-scoped `(vendor_id, tenant_id, branch_id)`.
- **Vendor on multiple tenants** — branch grants never leak across tenants: the same vendor gets an independent grant list per tenant workspace.

### Notifications & audit

Notify vendor admin on access grant/revoke. Audit: branch create/update/deactivate, every `branch_vendor_access` change (who granted what to whom).

### KPIs / reports

Branches per tenant, fulfillment share by branch, vendor-delegated branch utilization.

### Risks & edge cases

Deleting a branch with live inventory (block — require transfer first); revoking `can_fulfill` while a vendor shipment is in flight (allow completion, block new); default-origin branch deactivated (force tenant to pick a new default before saving).

### Open decisions

1. Are internal warehouses a branch `type` or a separate Inventory-module concept?
2. Do branch operating hours reuse Core's `working_hours` morphs (recommended) or a new table?
