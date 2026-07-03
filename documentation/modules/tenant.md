# Tenant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL).

**Namespace**: `Modules\Tenant`
**Guards**: `auth:admin-api` (admin routes), `auth:tenant-api` (tenant routes)
**Route files**: `admin-api.php`, `tenant-api.php`

## Responsibility

Manages tenant organizations (the businesses using the platform), their
administrative staff, physical branches, working hours,
tenant-scoped role and permission definitions, and tenant commerce settings.
Tenant owners are TenantAdmins with `is_owner = true`.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Tenant` | `tenants` | `code`, `type`, `is_active`, `email`, `phone`, `image` |
| `TenantTranslation` | `tenant_translations` | `tenant_id`, `locale`, `name`, `slug` |
| `TenantRole` | `tenant_roles` | `permission_type`, `permissions` (JSON), `created_by`, `updated_by` |
| `TenantRoleTranslation` | `tenant_role_translations` | `tenant_role_id`, `locale`, `name`, `description` |
| `TenantAdmin` | `tenant_admins` | `tenant_id`, `role_id`, `name`, `username`, `email`, `phone`, `password`, `is_active`, `blocked`, `is_owner` |
| `TenantAdminProfile` | `tenant_admin_profiles` | `admin_id`, `preferred_locale`, `bio`, `preferences`, `additional_information`, `date_of_birth`, `gender`, `nationality`, `national_id` |
| `TenantAdminAddress` | `tenant_admin_addresses` | `tenant_id`, `admin_id`, `type`, `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code` |
| `TenantAdminOtp` | `tenant_admin_o_t_ps` | `admin_id`, `otp`, `expires_at` |
| `TenantAdminFcmToken` | `tenant_admin_fcm_tokens` | `tenant_admin_id`, `token`, `device_id`, `device_type`, `is_active`, `expires_at` |
| `TenantBranch` | `tenant_branches` | `tenant_id`, `phone`, `email` (physical address is a 1:1 `BranchAddress`) |
| `TenantBranchTranslation` | `tenant_branch_translations` | `tenant_branch_id`, `locale`, `name`, `slug` |
| `BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `type`, `label`, `phone`, `address`, `city_id`, `state_id`, `country_id`, `postal_code`, `latitude`, `longitude` |
| `BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |
| `TenantSetting` | `tenant_settings` | `tenant_id`, `currency_id`, `timezone`, `tax_mode`, `tax_percentage`, `payment_gateway`, `shipping_origin_country_id`, `shipping_origin_city_id`, `allow_guest_checkout`, `marketplace_mode`, `vendor_marketplace_enabled`, `low_stock_threshold`, `return_window_days`, `vendor_product_auto_publish` |

## Database Tables

### `tenants`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | unique |
| `type` | tinyint | default `1`; index |
| `is_active` | tinyint | default `1`; index |
| `email` | varchar | unique; index |
| `phone` | varchar | unique; index |
| `image` | varchar | nullable (logo) |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(is_active, type)`, `INDEX(code)`

---

### `tenant_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | nullable |
| `slug` | varchar(191) | nullable; index |

Unique: `(tenant_id, locale)`

---

### `tenant_roles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `permission_type` | varchar | nullable |
| `permissions` | json | nullable |
| `created_by` | bigint unsigned | nullable |
| `updated_by` | bigint unsigned | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(permission_type)`

---

### `tenant_role_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_role_id` | bigint unsigned | FK → tenant_roles, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | nullable |
| `description` | text | nullable |

Unique: `(tenant_role_id, locale)`

---

### `tenant_admins`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `role_id` | bigint unsigned | nullable; FK → tenant_roles, set null |
| `name` | varchar | — |
| `username` | varchar | — |
| `email` | varchar | — |
| `phone` | varchar | — |
| `password` | varchar | — |
| `birth_date` | date | nullable |
| `image` | varchar | nullable |
| `email_verified_at` | timestamp | nullable |
| `phone_verified_at` | timestamp | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `blocked` | tinyint unsigned | default `0` |
| `is_owner` | tinyint unsigned | default `0`; marks this admin as a tenant owner |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `last_login_at` | timestamp | nullable |
| `deleted_by_user_at` | timestamp | nullable; index |
| `last_failed_login_at` | timestamp | nullable |
| `login_attempts` | int unsigned | default `0` |
| `remember_token` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, username)`, `(tenant_id, email)`, `(tenant_id, phone)`. Indexes: `INDEX(email, is_active)`, `INDEX(phone, is_active)`, `INDEX(tenant_id, is_active)`, `INDEX(role_id)`, `INDEX(username)`, `INDEX(blocked, is_active)`, `INDEX(tenant_id, is_owner)`

---

### `tenant_admin_profiles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `admin_id` | bigint unsigned | unique; FK → tenant_admins, cascade |
| `preferred_locale` | varchar(5) | default `ar` |
| `bio` | text | nullable |
| `preferences` | json | nullable |
| `additional_information` | json | nullable |
| `date_of_birth` | date | nullable |
| `gender` | enum(male, female, other) | nullable |
| `nationality` | varchar | nullable |
| `national_id` | varchar | nullable |

---

### `tenant_admin_addresses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `admin_id` | bigint unsigned | FK → tenant_admins, cascade |
| `type` | tinyint | `TenantAdminAddressType` enum; default `HOME` |
| `label` | varchar | nullable |
| `phone` | varchar | nullable |
| `address` | varchar | — |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `city_id` | bigint unsigned | nullable (soft ref, no FK) |
| `state_id` | bigint unsigned | nullable (soft ref, no FK) |
| `country_id` | bigint unsigned | nullable (soft ref, no FK) |
| `postal_code` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, admin_id)`, `UNIQUE(admin_id)` (enforces the TenantAdmin → TenantAdminAddress 1:1), `INDEX(city_id)`, `INDEX(state_id)`, `INDEX(country_id)`

---

### `tenant_admin_o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `admin_id` | bigint unsigned | FK → tenant_admins, cascade |
| `expires_at` | timestamp | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tenant_admin_fcm_tokens`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_admin_id` | bigint unsigned | nullable; FK → tenant_admins, cascade |
| `token` | varchar | nullable |
| `device_id` | varchar | nullable |
| `device_type` | varchar | nullable |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_admin_id, is_active)`

---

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
> `branch_addresses` table, joined 1:1 on `branch_id`.

---

### `tenant_branch_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_branch_id` | bigint unsigned | FK → tenant_branches, cascade |
| `locale` | varchar | index |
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
| `city_id` | bigint unsigned | nullable (soft ref, no FK) |
| `state_id` | bigint unsigned | nullable (soft ref, no FK) |
| `country_id` | bigint unsigned | nullable (soft ref, no FK) |
| `postal_code` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, branch_id)`, `INDEX(city_id)`, `INDEX(state_id)`, `INDEX(country_id)`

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

### `tenant_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | unique; FK → tenants, cascade |
| `currency_id` | bigint unsigned | nullable; FK → currencies, set null |
| `timezone` | varchar(50) | default `UTC` |
| `tax_mode` | enum(inclusive, exclusive, none) | default `none` |
| `tax_percentage` | decimal(5,2) | default `0` |
| `payment_gateway` | varchar | nullable |
| `shipping_origin_country_id` | bigint unsigned | nullable; FK → countries |
| `shipping_origin_city_id` | bigint unsigned | nullable; FK → cities |
| `logo` | varchar | nullable |
| `favicon` | varchar | nullable |
| `allow_guest_checkout` | tinyint unsigned | default `1` |
| `marketplace_mode` | enum(single_vendor, multi_vendor) | default `multi_vendor` |
| `vendor_marketplace_enabled` | tinyint unsigned | default `1` |
| `low_stock_threshold` | integer | default `5` |
| `return_window_days` | integer | default `14` |
| `vendor_product_auto_publish` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

## Active API Endpoints

Verified against the route files (2026-07-03). Auth endpoints (login/logout/me)
are registered by `Modules\Auth` — see [auth.md](auth.md). Tenant staff, roles,
and permissions endpoints are registered by `Modules\TenantAdmin` but documented
here since this doc covers both modules.

### Admin (`admin-api` guard) — `Tenant` module

```
GET    /api/admin/v1/tenants                              index
GET    /api/admin/v1/tenants/list-dropdown                dropdown
GET    /api/admin/v1/tenants/{id}                         show
POST   /api/admin/v1/tenants                              store
PUT    /api/admin/v1/tenants/{id}                         update
DELETE /api/admin/v1/tenants/{id}                         destroy
PUT    /api/admin/v1/tenants/{id}/toggle-is-active        toggleIsActive
PUT    /api/admin/v1/tenants/update-working-hours/{id}    updateWorkingHours
PUT    /api/admin/v1/tenants/update-owners/{id}           updateOwners
POST   /api/admin/v1/tenants/export|import|import/validate

GET    /api/admin/v1/tenant-branches                      index
GET    /api/admin/v1/tenant-branches/list-dropdown        dropdown
GET    /api/admin/v1/tenant-branches/tenant/{tenantId}    getByTenantId
GET    /api/admin/v1/tenant-branches/{id}                 show
POST   /api/admin/v1/tenant-branches                      store
PUT    /api/admin/v1/tenant-branches/{id}                 update
DELETE /api/admin/v1/tenant-branches/{id}                 destroy
POST   /api/admin/v1/tenant-branches/export|import|import/validate
```

### Admin (`admin-api` guard) — `TenantAdmin` module

```
GET    /api/admin/v1/tenant-admins                        index (all tenants)
GET    /api/admin/v1/tenant-admins/list-dropdown          dropdown
GET    /api/admin/v1/tenant-admins/tenant/{tenantId}      indexTenantAdmins
GET    /api/admin/v1/tenant-admins/{id}                   show
POST   /api/admin/v1/tenant-admins                        store
PUT    /api/admin/v1/tenant-admins/{id}                   update
DELETE /api/admin/v1/tenant-admins/{id}                   destroy
POST   /api/admin/v1/tenant-admins/{id}/deactivate        deactivateAdmin
POST   /api/admin/v1/tenant-admins/{id}/restore-account   restore
POST   /api/admin/v1/tenant-admins/export|import|import/validate

GET    /api/admin/v1/tenant-permissions                   tenant ACL catalog
GET    /api/admin/v1/tenant-roles                         index
GET    /api/admin/v1/tenant-roles/all                     without pagination
GET    /api/admin/v1/tenant-roles/{id}                    show
POST   /api/admin/v1/tenant-roles                         store
PUT    /api/admin/v1/tenant-roles/{id}                    update
DELETE /api/admin/v1/tenant-roles/{id}                    destroy
```

### Tenant (`tenant-api` guard, tenant-scoped)

```
GET    /api/tenant/v1/me                                  own tenant profile
PUT    /api/tenant/v1/me                                  update own tenant
POST   /api/tenant/v1/me/update-working-hours             updateWorkingHours
POST   /api/tenant/v1/me/update-owners                    updateOwners
GET    /api/tenant/v1/dealer-platform/tenants             browse other tenants
GET    /api/tenant/v1/dealer-platform/tenants/{id}        show other tenant

GET    /api/tenant/v1/tenant-branches                     index (own tenant)
GET    /api/tenant/v1/tenant-branches/tenant/{tenantId}   getByTenantId
GET    /api/tenant/v1/tenant-branches/{id}                show
POST   /api/tenant/v1/tenant-branches                     store
PUT    /api/tenant/v1/tenant-branches/{id}                update
DELETE /api/tenant/v1/tenant-branches/{id}                destroy

GET    /api/tenant/v1/tenant-roles                        index
GET    /api/tenant/v1/tenant-roles/list-dropdown          dropdown
GET    /api/tenant/v1/tenant-roles/all                    without pagination
GET    /api/tenant/v1/tenant-roles/{id}                   show
GET    /api/tenant/v1/tenant-admins                       staff index
POST   /api/tenant/v1/tenant-admins                       store
PUT    /api/tenant/v1/tenant-admins/{id}                  update
DELETE /api/tenant/v1/tenant-admins/{id}                  destroy
GET    /api/tenant/v1/tenant-admins/{id}                  show
POST   /api/tenant/v1/tenant-admins/{id}/deactivate       deactivate
POST   /api/tenant/v1/tenant-admins/export|import|import/validate
GET    /api/tenant/v1/permissions                         tenant ACL catalog
```

### Public (in `user-api.php`, no auth middleware)

```
GET    /api/user/v1/tenant-branches                       storefront branch list
GET    /api/user/v1/tenant-branches/tenant/{tenantId}     branches of a tenant
GET    /api/user/v1/tenant-branches/{id}                  branch detail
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
