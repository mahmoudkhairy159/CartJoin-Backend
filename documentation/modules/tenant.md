# Tenant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-28 (routes, models, ACL, tenant resolution). Spec `028-tenant-admin-audit` implemented & merged 2026-07-28 (`tenant_roles` now tenant-scoped; bulk import, role scoping, and per-tenant uniqueness hardened).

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
| `TenantRole` | `tenant_roles` | `tenant_id`, `permission_type`, `permissions` (JSON), `created_by`, `updated_by` |
| `TenantRoleTranslation` | `tenant_role_translations` | `tenant_role_id`, `locale`, `name`, `description` |
| `TenantAdmin` | `tenant_admins` | `tenant_id`, `role_id`, `name`, `username`, `email`, `phone`, `password`, `is_active`, `blocked`, `is_owner` |
| `TenantAdminProfile` | `tenant_admin_profiles` | `admin_id`, `preferred_locale`, `bio`, `preferences`, `additional_information`, `date_of_birth`, `gender`, `nationality`, `national_id` |
| `TenantAdminAddress` | `tenant_admin_addresses` | `tenant_id`, `admin_id`, `type`, `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code` |
| `TenantAdminOtp` | `tenant_admin_o_t_ps` | `admin_id`, `otp`, `expires_at` |
| `TenantAdminFcmToken` | `tenant_admin_fcm_tokens` | `tenant_admin_id`, `token`, `device_id`, `device_type`, `is_active`, `expires_at` |
| `TenantBranch` | `tenant_branches` | `tenant_id`, `phone`, `email` (physical address is a 1:1 `BranchAddress`) |
| `TenantBranchTranslation` | `tenant_branch_translations` | `tenant_branch_id`, `locale`, `name`, `slug` |
| `BranchAddress` | `branch_addresses` | `tenant_id`, `branch_id`, `type`, `phone`, `city_id`, `state_id`, `country_id`, `postal_code`, `latitude`, `longitude`; **translatable** `address` only |
| `BranchAddressTranslation` | `branch_address_translations` | `branch_address_id`, `locale`, `address` |
| `BranchVendorAccess` | `branch_vendor_access` | `tenant_id`, `branch_id`, `vendor_id`, `can_stock`, `can_fulfill` |
| `TenantSetting` | `tenant_settings` | `tenant_id`, `currency_id`, `timezone` (derived), `tax_rate` (derived), `shipping_origin_country_id`, `shipping_origin_state_id`, `shipping_origin_city_id`, `allow_guest_checkout`, `vendor_marketplace_enabled`, `return_window_days`, `vendor_product_auto_publish`, `review_auto_approve`, `seo_*` |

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
| `tenant_id` | bigint unsigned | **FK → tenants, cascade delete** (added by spec `028-tenant-admin-audit`; roles are tenant-scoped, not global) |
| `permission_type` | varchar | nullable |
| `permissions` | json | nullable |
| `created_by` | bigint unsigned | nullable |
| `updated_by` | bigint unsigned | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(permission_type)`, `INDEX(tenant_id)`, `FOREIGN(tenant_id) → tenants.id CASCADE`

> **Tenant scoping (post-028 audit):** `tenant_roles` is now partitioned by
> `tenant_id`. Roles are scoped to the owning tenant everywhere they are read or
> assigned — a tenant admin can only list, view, and assign their own tenant's
> roles; cross-tenant role access returns 404 and cross-tenant role assignment is
> rejected with a 422. The migration that introduced the column backfilled it by
> duplicating each referenced role once per distinct referencing tenant and
> repointing `tenant_admins.role_id` to its tenant's copy (zero capability loss).
> The Platform Admin (`admin-api`) surface remains cross-tenant by design and
> sets `tenant_id` explicitly when creating a role.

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
| `phone` | varchar | nullable |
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

### `tenant_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | unique; FK → tenants, cascade |
| `currency_id` | bigint unsigned | nullable; FK → currencies |
| `timezone` | varchar(64) | default `UTC`. **DERIVED** — `TenantSettingObserver` copies `countries.timezone` of the shipping-origin country whenever that country changes. Not writable via any API |
| `tax_rate` | decimal(8,4) | default `0`. **DERIVED** — `Modules\Tax`'s `TaxObserver` mirrors the tenant's active `taxes.rate` here after every tax write/delete. Not writable via any API |
| `shipping_origin_country_id` | bigint unsigned | nullable; FK → countries |
| `shipping_origin_state_id` | bigint unsigned | nullable; FK → states; must belong to the origin country |
| `shipping_origin_city_id` | bigint unsigned | nullable; FK → cities; must belong to the origin state |
| `allow_guest_checkout` | tinyint unsigned | default `1` |
| `vendor_marketplace_enabled` | tinyint unsigned | default `1` |
| `return_window_days` | integer | default `14` |
| `vendor_product_auto_publish` | tinyint unsigned | default `0` |
| `review_auto_approve` | tinyint unsigned | default `0`; owned by `Modules/Review`'s endpoint |
| `seo_google_analytics_id` | varchar(50) | nullable; owned by `Modules/Seo`'s endpoint |
| `seo_google_tag_manager_id` | varchar(50) | nullable |
| `seo_facebook_pixel_id` | varchar(50) | nullable |
| `seo_robots_custom` | text | nullable |
| `seo_noindex_out_of_stock` | tinyint unsigned | default `0` |
| `seo_sitemap_change_frequency` | varchar(20) | default `weekly` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |
| `created_by_id` / `created_by_type` | nullableMorphs | REQ-032-007 actor tracking |
| `updated_by_id` / `updated_by_type` | nullableMorphs | REQ-032-007 actor tracking |

A row is created automatically for every tenant by `TenantObserver::created()`
(REQ-032-003), seeded from the `default_*` platform settings — no manual
provisioning step, and no tenant can exist without settings.

**Removed 2026-08-25** (no consumer anywhere in the codebase; the schema is
recreated from scratch, not migrated): `tax_mode` and `tax_percentage`
(superseded by the derived `tax_rate`), `payment_gateway` (gateway config lives
in `Modules/Payment`'s own `payment_gateways` table), `logo`/`favicon` (never
had an upload endpoint; `tenants.image` is the tenant logo),
`low_stock_threshold` (thresholds are per-`inventory_balances` row) and
`marketplace_mode` (`vendor_marketplace_enabled` already expresses the same
single-vendor/multi-vendor choice).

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

GET    /api/tenant/v1/tenant-branches                     index (own tenant)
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

> **Removed (REQ-027-002):** the former `GET /api/tenant/v1/dealer-platform/tenants`
> and `GET /api/tenant/v1/dealer-platform/tenants/{id}` routes were deleted —
> they pointed at controller methods that never existed and 500'd on every
> request. The "browse other tenants" capability is not a designed feature;
> if ever wanted it should get its own spec.

> **Removed (post-027 review):** `GET /api/tenant/v1/tenant-branches/tenant/{tenantId}`
> took the `{tenantId}` path segment and passed it straight to the repository
> with no check against the authenticated tenant admin's own `tenant_id` —
> any tenant admin could read another tenant's branches by ID, a genuine
> cross-tenant leak the 027 audit's own research missed. `index()` (which
> forces `tenant_id = $this->tenantId` via `indexFilters()`) is the only
> supported way to list own-tenant branches.

### Customer (`user-api` guard, no auth required — public storefront surface)

```
GET    /api/user/v1/tenant-branches        storefront branch list, scoped to the resolved tenant
GET    /api/user/v1/tenant-branches/{id}   branch detail (cross-tenant → 404)
```

> **BUG-001/DOC-001 (supersedes the 027 query-selector design below):** these
> endpoints never accept a `tenant_id`/`code` selector and never require
> authentication. The tenant is resolved by the canonical storefront
> mechanism — see "Tenant Resolution (actual mechanism)". A resolved,
> different-tenant `{id}` and an unresolvable tenant both return **404**
> (never 422/403), and the resource never exposes `tenant_id`.
>
> The `GET /api/user/v1/tenant-branches/tenant/{tenantId}` route referenced by
> the original 027 design was removed (it took the tenant id from the path
> with none of the current validation) and never replaced — `index()` is the
> only supported listing path.

## Tenant Resolution (actual mechanism)

Tenant resolution is **package-assisted, application-owned**: `stancl/tenancy`
supplies the tenant model contract/lifecycle helpers and the shared-database
Eloquent scope; the application owns identity, membership, and status policy.
`InitializeCurrentTenant` (global `api` middleware,
`app/Http/Middleware/InitializeCurrentTenant.php`) is the single source of
truth — it resolves the tenant per surface and calls
`TenantContextInterface::initialize()` before the controller runs. The
pre-adoption guard-only/`ResolvesTenantContext`-trait description below no
longer reflects the code and is retained only as historical context for the
superseded `027-tenant-audit` decisions.

- `tenant-api` → the authenticated Tenant Admin's own `tenant_id` claim.
- `vendor-api` → the approved workspace tenant resolved by
  `ResolveVendorTenantMiddleware` (`X-Tenant-ID`, validated against
  `tenant_vendors WHERE status = approved`).
- `user-api`, authenticated → the Customer's own `tenant_id` claim; an
  `X-Tenant-ID` header that disagrees with the claim is rejected.
- `user-api`/guest (no token) and any unauthenticated storefront request →
  `StorefrontTenantResolver`: a validated `X-Tenant-ID` header, or the
  request's subdomain, resolved against `TenantStatusPolicy`.
- `admin-api` → never resolved; the Platform Admin is intentionally
  cross-tenant.
- `tenant_id` always comes from this resolved context — **never from the
  request body or a query parameter** (constitution Principle I).
- Lifecycle is a single `is_active` boolean, toggled by `toggleIsActive`.
  There is **no `status` column** and no suspend/activate state machine
  (suspension is a separate `TenantStatusPolicy` concern — see the workflow
  doc's "Suspension and remediation contract").
- One emergency rollback switch (`config('tenancy.enabled')`, env
  `TENANCY_PACKAGE_ENABLED`, default **off**) exists: when disabled,
  `InitializeCurrentTenant` is a true no-op for every surface and no tenant is
  ever initialized — this is a platform-wide kill switch, not specific to
  Tenant-branch browsing.

### Defence-in-depth filtering (global scope + explicit Repository predicate)

Classified tenant-owned models (branch/settings/address) use the automatic
`BelongsToCurrentTenant` scope. Repositories additionally retain an explicit
`tenant_id` predicate as a second layer — a scope bug or an unscoped raw
query never becomes a cross-tenant leak on its own. For example:

```php
// TenantBranchRepository::getByTenantId() — explicit WHERE, defence-in-depth
// alongside the model's BelongsToCurrentTenant scope, not instead of it.
$query = $this->model->where('tenant_id', $tenantId)->filter($filters);
```

Keep tenant filtering centralized in the Repository, not scattered across
controllers/services.

### Cross-tenant isolation rules

- `tenant_id` always comes from resolved canonical context, never the
  request body or a query parameter.
- A cross-tenant resource request returns **404, not 403** (prevents
  tenant/branch existence enumeration).
- Slugs, branch names, and other uniques are **per-tenant** — enforced by
  the Repository's tenant-filtered queries and per-tenant uniqueness checks
  in the FormRequests.
- **Tenant roles are tenant-scoped** (post-028 audit): `tenant_roles.tenant_id`
  partitions the role catalog by tenant. The tenant-guard role list/dropdown/
  show are filtered to the acting tenant; cross-tenant role access → 404; and
  a `role_id` belonging to another tenant is rejected on store/update/import
  with a 422 (never silently accepted). The Platform Admin surface is
  cross-tenant by design.
- **Bulk import never mutates another tenant's admin** (post-028 audit): the
  import's existing-record match filters by `tenant_id`; a foreign-tenant
  email/username/phone match creates a new tenant-scoped record instead of
  updating the other tenant's admin. TenantAdmin email/phone/username
  uniqueness is validated per-tenant, matching the DB's composite
  `(tenant_id, …)` unique constraints.

## Dependencies

`Core`, `User`, `Notification`

## Tenancy Ownership (Feature 077)

`tenants` is `ROOT`; settings, branches, and branch addresses are `T`; translations and branch-vendor access are `P→T`/pivot. Tenant admins, addresses, and roles are `T`; their translations and actor-child records remain parent-linked or explicitly documented `T?` where no direct tenant column exists.

## Store/Marketplace roadmap integration — 18 November 2026

The canonical commerce policy and versioned subscription entitlements now apply to new sales and capacity writes. Existing servicing and tenant-private records remain available under their existing permissions. See [Subscription and onboarding](subscription.md) for the implemented state machine, quota counts, exception recovery and test-only provider boundary.

## Merchant lifecycle source evidence (development, 19 November 2026)

`MerchantLifecycleReadInterface` provides bounded inception batches and tenant summaries for the merchant lifecycle report. A tenant inception is the retained observation of its creation, not a claimed earlier founding date or a completed onboarding checklist. Application provisioning retains its original application binding and final Store/Marketplace mode rather than treating the temporary default Store setting as the selected offer.

Owner access is recorded only after successful tenant JWT authentication and all account gates. The login stamp and source receipt share a transaction; receipt failure invalidates the new token. Non-owner and failed logins do not activate the milestone. An earlier test login does not consume the first genuine owner access. Later `last_login_at` edits or owner removal do not rewrite this retained fact. No credentials, contact data, token, IP address or user agent enter the report source.

Occurred and recorded clocks retain six fractional digits. Reads use an exclusive knowledge cutoff and explicit tenant predicates before pagination. Frozen rollout diagnostics identify missing historical baselines; current mutable state cannot backfill them. `tenant.merchant_lifecycle_source_is_test` is trusted server configuration only. A test package payment does not classify an otherwise genuine tenant as a test entity.

Normal tenant journals cascade with their tenant. The minimal central `deleted_tenant_merchant_inceptions` and frozen legacy diagnostics intentionally have neither a tenant cascade foreign key nor an automatic tenant scope. They retain anonymous original source/scope identifiers, clocks and provenance flags, without names, contacts or commerce payloads. A scoped ephemeral snapshot is collected before deletion; publication happens only after successful SQL deletion through `MerchantScopeDeleted`. A rejected SQL delete publishes nothing, and an outer rollback restores both private journals and marker state. Global reads retain a known original inception with `scope_unavailable: true`; inaccessible activity is unknown, not zero or churn. This is not evidence that deletion had already happened at an earlier reporting cutoff.

This source checkpoint supports [merchant lifecycle analytics](../planning/35-merchant-lifecycle-analytics.md). It does not assert dashboard, browser or media acceptance.
