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
`GET /api/tenant/v1/tenants/suspension-state` in earlier drafts of this doc
was never the live route — the endpoint has always lived at
`GET /api/tenant/v1/me/suspension-state` (`Modules/Tenant/routes/tenant-api.php`).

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
1. Configure tenant_settings (a row already exists — TenantObserver::created()
   provisions one for every tenant from the platform defaults)
   - currency_id
   - shipping origin: country + state + city, sent together as a unit
     (timezone is then derived from the country automatically)
   - allow_guest_checkout, vendor_marketplace_enabled, return_window_days

   tax_rate is NOT configured here — create the tenant's Tax row and
   TaxObserver mirrors the rate onto the settings row.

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

There is no `is_main`/default-branch column on `tenant_branches` — every
branch is equivalent for fulfillment-origin selection; shipping calculation
takes an explicit location when one is required.

## Multi-Tenant Data Flow (canonical mechanism — supersedes any older guard-only description)

```mermaid
flowchart LR
  Request --> API[global api middleware]
  API --> Init[InitializeCurrentTenant]
  Init --> |tenant-api / vendor-api / user-api claim| Context[TenantContext.resolve]
  Init --> |guest storefront| Resolver[StorefrontTenantResolver]
  Resolver --> |X-Tenant-ID header or subdomain| Context
  Context --> |TenantContextInterface::id| Repository
  Repository --> |WHERE tenant_id = ? / BelongsToCurrentTenant scope| TenantOwnedQuery
  TenantOwnedQuery --> DB[(Shared Database)]
```

`InitializeCurrentTenant` (global `api` middleware, `app/Http/Middleware/InitializeCurrentTenant.php`)
resolves the tenant per surface and calls `TenantContextInterface::initialize()`
before the controller runs:
- `tenant-api` → the authenticated Tenant Admin's own `tenant_id` claim.
- `vendor-api` → the approved workspace tenant resolved by
  `ResolveVendorTenantMiddleware` (`X-Tenant-ID`, validated against
  `tenant_vendors WHERE status = approved`).
- `user-api`, authenticated → the Customer's own `tenant_id` claim.
- `user-api`/guest (no token) and any unauthenticated storefront request →
  `StorefrontTenantResolver`: a validated `X-Tenant-ID` header, or the
  request's subdomain, resolved against `TenantStatusPolicy`.
- `admin-api` → never resolved; the Platform Admin is cross-tenant by design.

Tenant-owned models classified onto `BelongsToCurrentTenant` are automatically
scoped by `TenantContextInterface::id()`; Repositories additionally retain an
explicit `tenant_id` predicate as defence in depth (constitution Principle I —
never trust a single layer). `tenant_id` is never read from the request body
or an ignored query parameter, and a cross-tenant/unresolvable request always
returns **404**, never 403 or 422.

One emergency rollback switch (`config('tenancy.enabled')`, env
`TENANCY_PACKAGE_ENABLED`) exists: when disabled, `InitializeCurrentTenant` is
a true no-op and no tenant is ever initialized for any surface. This is a
platform-wide kill switch, not a Tenant-module-specific behavior — every
tenant-scoped endpoint (not just tenant-branches) depends on it being enabled
in normal operation.
