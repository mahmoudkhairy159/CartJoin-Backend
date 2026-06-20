# Tenant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tenant`
**Guards**: `auth:admin` (admin routes), `auth:tenant-admin` (tenant routes)
**Route files**: `admin-api.php`, `tenant-api.php`

## Responsibility

Manages tenant organizations (the businesses using the platform), their
administrative staff, physical branches, owner records, working hours,
tenant-scoped role and permission definitions, and tenant commerce settings.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Tenant` | `tenants` | `code`, `type`, `status`, `email`, `phone`, `image` |
| `TenantTranslation` | `tenant_translations` | `tenant_id`, `locale`, `name`, `slug` |
| `TenantAdmin` | `tenant_admins` | `tenant_id`, `name`, `email`, `password`, `status`, `is_owner` |
| `TenantBranch` | `tenant_branches` | `tenant_id`, `name`, `city_id`, `address`, `phone`, `is_main` |
| `TenantRole` | `tenant_roles` | `tenant_id`, `status` |
| `TenantOwner` | `tenant_owners` | `tenant_id`, `user_id` |
| `TenantSetting` | `tenant_settings` | `tenant_id`, `currency_id` (FK→currencies, nullable), `timezone`, `tax_mode`, `payment_gateway`, `vendor_marketplace_enabled`, etc. |

## Planned Extension: `tenant_settings`

Add a dedicated `tenant_settings` table (or flat columns model) to store
per-tenant commerce configuration:

| Setting | Type | Default |
|---|---|---|
| `currency_id` | FK → currencies (nullable) | null |
| `timezone` | varchar | `UTC` |
| `tax_mode` | enum | `none` |
| `tax_percentage` | decimal | `0.00` |
| `payment_gateway` | varchar | `cod` |
| `shipping_origin_country_id` | FK | null |
| `allow_guest_checkout` | unsignedTinyInteger | `1` |
| `marketplace_mode` | enum | `multi_vendor` |
| `vendor_marketplace_enabled` | unsignedTinyInteger | `1` |
| `low_stock_threshold` | int | `5` |

## Active API Endpoints

```
// Admin surface
GET|POST         /api/admin/tenants
GET|PUT|DELETE   /api/admin/tenants/{tenant}
POST             /api/admin/tenants/{tenant}/suspend
POST             /api/admin/tenants/{tenant}/activate

// Tenant admin surface
POST  /api/tenant/auth/login
POST  /api/tenant/auth/logout
GET   /api/tenant/auth/me
PUT   /api/tenant/profile

GET|POST         /api/tenant/admins
GET|PUT|DELETE   /api/tenant/admins/{admin}
GET|POST         /api/tenant/roles
GET|PUT|DELETE   /api/tenant/roles/{role}
GET              /api/tenant/permissions

GET|POST         /api/tenant/branches
GET|PUT|DELETE   /api/tenant/branches/{branch}

GET|PUT          /api/tenant/settings
```

## Tenant Scope Enforcement

Tenant scoping is provided by the **`stancl/tenancy`** package (single-database mode).

- The `Tenant` model extends `Stancl\Tenancy\Database\Models\Tenant` and uses
  the `HasDomains` trait for subdomain/custom-domain resolution.
- All primary models (Product, Order, Cart, etc.) use the `BelongsToTenant` trait
  which auto-applies `WHERE tenant_id = tenant('id')` on every query.
- Secondary models (OrderItem, CartItem, etc.) use `BelongsToPrimaryModel`.
- Tenant initialization is handled by package middleware:
  - `InitializeTenancyByDomainOrSubdomain` — for browser/storefront access
  - `InitializeTenancyByRequestData` (header `X-Tenant-ID`) — for API clients
- The active tenant is accessible anywhere via `tenant()` and `tenant('id')`.
- Platform-admin cross-tenant queries use `withoutTenancy()`.
- The `DatabaseTenancyBootstrapper` is **disabled** (no per-tenant database switching).

## Dependencies

`Core`, `User`, `Notification`
