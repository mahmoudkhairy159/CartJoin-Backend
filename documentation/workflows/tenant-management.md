# Tenant Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Tenant Provisioning (Platform Admin)

## Suspension and remediation contract

Suspension is evaluated by the canonical `TenantStatusPolicy`, independently of
the authenticated guard's legacy active scope. A suspended tenant receives the
same 404 envelope on storefront, customer, vendor, background, console, and all
non-allowlisted tenant-admin operations. Only explicitly named authentication,
own-profile/suspension-state, billing/subscription, and reactivation routes are
reachable. `GET /api/tenant/v1/tenants/suspension-state` returns the status and
remediation signal without exposing another tenant. Newly added routes are
denied until deliberately added to `SuspendedTenantAllowlist`.

```mermaid
flowchart TD
  A[Platform admin creates tenant] --> B[code auto-generated, set email, type, is_active]
  B --> C[Add translations: name and slug per locale]
  C --> D[Tenant is active and accessible is_active = 1]
  D --> E[Create initial TenantAdmin as owner]
  E --> F[Assign default commerce settings in tenant_settings]
  F --> G[Tenant admin can now log in and configure their store]
```

## Tenant Commerce Setup (Tenant Admin)

After a tenant is provisioned, the tenant owner configures their store:

```
1. Configure tenant_settings
   - currency, timezone, tax_mode, tax_percentage
   - payment_gateway preference
   - shipping_origin_country_id
   - allow_guest_checkout, vendor_marketplace_enabled

2. Set up branches (physical locations / warehouses)

3. Create inventory locations (map to branches)

4. Set up shipping zones, methods, and rates

5. Configure payment gateway credentials

6. Create team roles with appropriate permissions

7. Invite additional tenant admins and assign roles

8. Begin catalog setup (categories → brands → products)
```

## Tenant Admin Role Management

Tenant roles follow the same RBAC pattern as platform admin roles:
- `tenant_roles` table stores roles with `tenant_id` (roles are tenant-scoped,
  not a global catalog — enforced since spec `028-tenant-admin-audit`)
- Roles are assigned to tenant admins via the `tenant_admins.role_id` foreign
  key (there is no `tenant_role_admin` pivot)
- Permission keys come from each module's `acl.php`
- Tenant owner (`is_owner = true`) bypasses permission checks within their tenant
- A tenant admin cannot grant permissions they do not themselves hold
- A tenant admin can only list, view, and assign their **own** tenant's roles;
  cross-tenant role access returns 404 and cross-tenant `role_id` assignment is
  rejected with a 422

## Tenant Active-State Toggling (Platform Admin)

Tenant lifecycle is a single `is_active` boolean — there is **no** `status`
column and no separate suspend/activate state machine or routes.

```
Platform admin → PUT /api/admin/v1/tenants/{id}/toggle-is-active
  → Flips tenants.is_active (1 ↔ 0)
  → An inactive tenant is filtered out of storefront/active lists by the
    ActiveScope, but its row and tokens are not destroyed
```

> **Removed (REQ-027-001):** earlier docs described a `suspend`/`activate`
> workflow with dedicated routes (`POST .../suspend`, `POST .../activate`)
> and a `tenants.status` column. None of that exists in the schema or routes.
> If a true suspension feature (token invalidation, 503 storefront) is wanted,
> it should get its own spec.

## Tenant Branch Management

Branches represent physical locations and map to inventory locations:

```
TenantBranch
  └── InventoryLocation (tracks stock at this branch)
  └── WorkingHours (branch operating schedule)
```

The `is_main = true` branch is the default fulfillment origin for shipping
calculation when no specific location is specified.

## Multi-Tenant Data Flow

```mermaid
flowchart LR
  Request --> Guard[JWT guard resolves user]
  Guard --> |reads user.tenant_id| ResolvesTenantContext
  ResolvesTenantContext --> |passes tenant_id into| Repository
  Repository --> |WHERE tenant_id = ?| TenantOwnedQuery
  TenantOwnedQuery --> DB[(Shared Database)]
```

Every tenant-owned query is explicitly filtered by `tenant_id` in the module's
Repository (`app/Traits/ResolvesTenantContext.php` is the single source of the
resolved id). There is **no global tenant scope** today — `BelongsToTenant`
auto-scoping is planned for Feature 001 but not yet integrated. Platform admin
routes legitimately omit the filter, gated by the `permission:*` middleware.
