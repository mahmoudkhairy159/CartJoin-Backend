# Tenant Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Tenant Provisioning (Platform Admin)

```mermaid
flowchart TD
  A[Platform admin creates tenant] --> B[Set code, email, type, status]
  B --> C[Add translations: name and slug per locale]
  C --> D[Assign tenant domain or subdomain]
  D --> E[Tenant is active and accessible]
  E --> F[Create initial TenantAdmin as owner]
  F --> G[Assign default commerce settings in tenant_settings]
  G --> H[Tenant admin can now log in and configure their store]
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
- `tenant_roles` table stores roles with `tenant_id`
- `tenant_role_admin` pivot assigns roles to tenant admins
- Permission keys come from each module's `acl.php`
- Tenant owner (`is_owner = true`) bypasses permission checks within their tenant
- A tenant admin cannot grant permissions they do not themselves hold

## Tenant Suspension

```
Platform admin → POST /api/admin/tenants/{tenant}/suspend
  → Set tenants.status = suspended
  → All auth:tenant-admin tokens for this tenant become invalid
  → All auth:api (customer) tokens for this tenant become invalid
  → Storefront returns 503 "Tenant temporarily unavailable"
  → Scheduled orders and payment webhooks still process (do not block)
```

Reactivation:
```
POST /api/admin/tenants/{tenant}/activate
  → Set tenants.status = active
  → Storefront resumes normally
```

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
  Request --> ResolveTenantMiddleware
  ResolveTenantMiddleware --> |sets app current_tenant| TenantScope
  TenantScope --> |WHERE tenant_id = ?| AllTenantModels
  AllTenantModels --> DB[(Shared Database)]
```

Every tenant-owned model registers `TenantScope` as a global Eloquent scope.
Platform admin routes use `withoutGlobalScope(TenantScope::class)` to access
cross-tenant data.
