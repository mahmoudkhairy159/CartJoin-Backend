# Vendor Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and manage only their assigned vendor's data. Vendors are global organizations that can be approved onto one or more tenants. All architecture, workflows, permissions, and module planning must respect these relationships.

**Namespace**: `Modules\VendorAdmin`
**Guards**: `admin-api`, `vendor-api`
**Route files**: `admin-api.php`, `vendor-api.php`
**Route prefixes**: `api/admin/v1`, `api/vendor/v1`
**Priority**: P1 — required for marketplace operations

> **Status (implemented):** Vendor-admin CRUD (with profile + address), vendor-role CRUD,
> the vendor permission catalog, **and full vendor-admin authentication** (login, OTP
> password reset, profile, FCM, account self-service) are fully built across the Admin and
> Vendor-portal surfaces. Vendor auth is implemented in the `Auth` module against the
> `vendor-api` JWT guard.
>
> **Spec `031-vendor-admin-audit` — implemented & merged** (FF to `master`, commit
> `a7b7037`, 2026-07-29). Closed the rollout's recurring vendor-side isolation gaps:
> the vendor-portal `vendor-api` surface is now **dual-scoped** via the shared
> `ResolveVendorTenantMiddleware` (owned by `Vendor`/`030`) — a missing/invalid/non-approved
> `X-Tenant-ID` returns **404** before any controller; `vendor_roles` is now **vendor-scoped**
> (`vendor_id` added with a duplicate-per-vendor backfill, mirroring `028`'s `tenant_roles`
> fix), and the vendor-portal role list/dropdown/show is isolated (404 cross-vendor);
> admin/vendor-portal `destroy` now soft-removes via `deleted_by_user_at` (matching the
> self-service path) and `restore-account` clears the marker; `CheckPermission` returns
> HTTP 403 (was 401) and declares `strict_types=1`; ACL keys coordinated with `Vendor`
> (no duplicates — `vendor-documents.*`/`vendor-payout-accounts.*` owned by Vendor's
> `vendor_acl.php`). Feature tests written & registered in `phpunit.xml` (not executed —
> human override); no repository interfaces added (human override).

---

## Responsibility

Manages vendor staff accounts (`VendorAdmin`) that authenticate through the dedicated
`vendor-api` guard (JWT). A vendor admin belongs to one vendor organization and can only
manage that vendor's own staff (the vendor's identity is never read from the request body).

## Module Ownership Split

This module owns the **authenticated actor** + role/OTP/invite/profile/address models.
The org entity (`Vendor`, `TenantVendor`, `VendorAddress`, …) lives in the
`Vendor` module (see [vendor.md](vendor.md)). Migrations for the actor-side tables also
live here:

| Model | Table | Migration |
|---|---|---|
| `VendorAdmin` | `vendor_admins` | (created by `Vendor` module migration `2026_06_20_040200`) |
| `VendorRole` | `vendor_roles` | `2026_06_20_040150` (here); translations `2026_08_24_210000` |
| `VendorRoleTranslation` | `vendor_role_translations` | `2026_08_24_210000` (here) |
| `VendorAdminOtp` | `vendor_admin_otps` | `2026_06_20_040300` (here) |
| `VendorAdminInvite` | `vendor_admin_invites` | `2026_06_20_303100` (here) |
| `VendorAdminProfile` | `vendor_admin_profiles` | `2026_06_27_010000` (here) |
| `VendorAdminAddress` | `vendor_admin_addresses` | `2026_06_27_010100` (here) |
| `VendorAdminFcmToken` | `vendor_admin_fcm_tokens` | `2026_07_28_000000` (here) |

> **Note:** `vendor_admins` is created by the `Vendor` module (it must exist before the
> role/OTP/invite tables that FK into it). The `VendorAdmin` *model*, however, lives here.

---

## Models

| Model | Table | Key Fields |
|---|---|---|
| `VendorAdmin` | `vendor_admins` | `vendor_id`, `role_id` (FK→vendor_roles), `name`, `email`, `password`, `is_active`, `is_owner`, `blocked`, `login_attempts`, `last_failed_login_at`, `last_login_at`, `deleted_by_user_at` |
| `VendorRole` | `vendor_roles` | `vendor_id` (FK→vendors, **vendor-scoped** per `031`), `permission_type` (all\|custom), `permissions` (JSON), `created_by`, `updated_by`; **translatable** `name` + `description` via `vendor_role_translations` (mirrors `TenantRole`) |
| `VendorRoleTranslation` | `vendor_role_translations` | `vendor_role_id`, `locale`, `name`, `description` |
| `VendorAdminOtp` | `vendor_admin_otps` | `vendor_admin_id`, `otp`, `type`, `expires_at` |
| `VendorAdminFcmToken` | `vendor_admin_fcm_tokens` | `vendor_admin_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |
| `VendorAdminInvite` | `vendor_admin_invites` | `vendor_id`, `email`, `role_id`, `token_hash`, `expires_at`, `accepted_at`, `invited_by` (morph) |
| `VendorAdminProfile` | `vendor_admin_profiles` | `admin_id` (1:1), `preferred_locale`, `bio`, `preferences` (JSON), `additional_information` (JSON), `date_of_birth`, `gender`, `nationality`, `national_id` |
| `VendorAdminAddress` | `vendor_admin_addresses` | `vendor_id`, `admin_id` (1:1), `type` (VendorAdminAddressType), `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code` |

### `VendorAdmin` (the JWT user)

- Extends `Authenticatable`, implements `JWTSubject` (`PHPOpenSourceSaver\JWTAuth`).
- `FILES_DIRECTORY` is not set (no image column); password is hashed via mutator.
- `hasPermission($permission)` — `true` if `role.permission_type === 'all'`; for `custom`
  checks `in_array($permission, $role->permissions)`.
- Relations: `vendor()`, `role()`, `otps()`, `profile()` (HasOne), `address()` (HasOne),
  `fcmTokens()` (HasMany → `VendorAdminFcmToken`).

### `is_active`, not `status`

`vendor_admins` uses `is_active` (unsigned tinyint), **not** a `status` enum. There is no
`username`, no audit morphs, and no `tenant_id` column (vendor admins are vendor-scoped).
Self-delete sets `deleted_by_user_at` (not a hard delete); throttling uses `blocked` +
`login_attempts` + `last_failed_login_at`, mirroring `tenant_admins`.

---

## Database Tables

### `vendor_admins`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `role_id` | bigint unsigned | nullable; FK → vendor_roles, set null |
| `name` | varchar | — |
| `email` | varchar | unique |
| `password` | varchar | hashed |
| `is_active` | unsigned tinyint | default `1` (NOT a `status` enum) |
| `is_owner` | unsigned tinyint | default `0` |
| `blocked` | unsigned tinyint | default `0` — permanent admin/security block only (failed logins use temporary `login_attempts` lockout after 5 fails / 2 min, not this flag) |
| `login_attempts` | unsigned int | default `0` — failed-attempt counter |
| `last_failed_login_at` | timestamp | nullable — used by throttle check |
| `last_login_at` | timestamp | nullable — stamped on successful login |
| `deleted_by_user_at` | timestamp | nullable — self-delete soft marker |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id, is_active)`, `INDEX(role_id)`, `INDEX(blocked)`,
`INDEX(deleted_by_user_at)`

> The auth/throttling + soft-delete columns (`blocked`, `login_attempts`,
> `last_failed_login_at`, `last_login_at`, `deleted_by_user_at`) are added by
> migration `2026_06_28_000000_add_auth_columns_to_vendor_admins_table` to
> bring vendor auth to full parity with the tenant-admin pattern. `vendor_admins`
> has **no** `remember_token` column — all four guards are stateless JWT (no
> session/cookie guard reads it), so it was dropped from `admins` and
> `tenant_admins` too (it never existed on `vendor_admins` until briefly added
> and then removed in the same pass).

---

### `vendor_admin_fcm_tokens`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_admin_id` | bigint unsigned | FK → vendor_admins, cascade |
| `token` | varchar | — |
| `device_id` | varchar | nullable |
| `device_type` | varchar | nullable |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | unsigned tinyint | default `1` |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_admin_id, is_active)`.

> Added by migration `2026_07_28_000000_create_vendor_admin_fcm_tokens_table`,
> replacing the previous single `vendor_admins.fcm_token` column so a vendor
> admin can register multiple devices — matching `admin_fcm_tokens` and
> `tenant_admin_fcm_tokens`. `VendorAdminRepository::setFcmToken()` now
> `updateOrCreate()`s against this table via `VendorAdmin::fcmTokens()`, and
> `Notification\NotificationService::getUserFcmTokens()` picks it up
> automatically (it already checked for a generic `fcmTokens()` relation
> before falling back to a single `fcm_token` attribute).

---

### `vendor_admin_profiles` (1:1 with vendor_admins)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `admin_id` | bigint unsigned | FK → vendor_admins, cascade; `UNIQUE` (1:1) |
| `preferred_locale` | varchar(5) | default `ar` |
| `bio` | text | nullable |
| `preferences` | json | nullable |
| `additional_information` | json | nullable |
| `date_of_birth` | date | nullable |
| `gender` | enum(male, female) | nullable |
| `nationality` | varchar | nullable |
| `national_id` | varchar | nullable |

No timestamps.

---

### `vendor_admin_addresses` (1:1 with vendor_admins)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `admin_id` | bigint unsigned | FK → vendor_admins, cascade; `UNIQUE` (1:1) |
| `type` | tinyint | default `1` (VendorAdminAddressType: 1=HOME, 2=WORK, 3=OFFICE, 4=OTHER) |
| `label` | varchar | nullable |
| `phone` | varchar | nullable |
| `address` | varchar | required |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `city_id` / `state_id` / `country_id` | bigint unsigned | nullable (soft refs) |
| `postal_code` | varchar | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id, admin_id)`, `UNIQUE(admin_id)`, city/state/country indexes.

> This is the vendor **admin's personal** address (1:1), distinct from
> `vendor_addresses` (many-per-vendor org locations, see vendor.md).

---

### `vendor_roles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade; **NOT NULL** (vendor-scoped per `031`) |
| `permission_type` | tinyint | `1=all`, `2=custom` (cast via `VendorRolePermissionType`) |
| `permissions` | json | nullable (ignored when `permission_type = all`) |
| `created_by` / `updated_by` | bigint unsigned | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(permission_type)`, `INDEX(vendor_id)`.

Translatable fields (`name`, `description`) live in `vendor_role_translations` (Astrotomic),
mirroring `tenant_roles` / `tenant_role_translations`. API payloads use `{locale}.name` (required)
and `{locale}.description` (nullable, 3..5000). Name uniqueness is **per vendor + locale**.
List/search filters `search` against translated name/description.

### `vendor_role_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_role_id` | bigint unsigned | FK → vendor_roles, cascade |
| `locale` | varchar(10) | indexed |
| `name` | varchar | nullable |
| `description` | text | nullable |

Unique: `(vendor_role_id, locale)`. Migration: `2026_08_24_210000_create_vendor_role_translations_table`.

> `vendor_id` was added by `2026_07_29_000000_add_vendor_id_to_vendor_roles_table`
> (`specs/031-vendor-admin-audit` REQ-031-002), backfilled by duplicating each
> referenced role once per distinct referencing vendor and repointing every
> `vendor_admins.role_id` — the identical strategy used for `tenant_roles` in
> `specs/028-tenant-admin-audit`. Before this, `vendor_roles` was a global,
> unpartitioned catalog shared by every vendor. `down()` reverts the schema but
> leaves the now-vendor-owned copies in place (non-destructive).

---

### `vendor_admin_otps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_admin_id` | bigint unsigned | FK → vendor_admins, cascade |
| `otp` | varchar | — |
| `type` | varchar | — |
| `expires_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

---

### `vendor_admin_invites`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `email` | varchar | — |
| `role_id` | bigint unsigned | nullable |
| `token_hash` | varchar | — |
| `expires_at` | timestamp | nullable |
| `accepted_at` | timestamp | nullable |
| `invited_by_id` / `invited_by_type` | — | nullableMorphs |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id, email)`, `INDEX(token_hash)`

---

## Layering (Controller → Service → Repository → Model)

Same shared base layer as the rest of the platform (`Modules\BaseModule`).

### Services & Contracts

| Interface | Implementation |
|---|---|
| `VendorAdminServiceInterface` | `VendorAdminService` |
| `VendorRoleServiceInterface` | `VendorRoleService` |
| `VendorPermissionServiceInterface` | `VendorPermissionService` |

All three are bound in `VendorAdminServiceProvider::registerServices()`.

### Key Service Methods

**`VendorAdminService`**
- `createOne(array $data)` — creates the admin + optional nested `profile` + `address`
  (1:1) in one transaction; copies `vendor_id` from the owning admin onto the address.
- `updateOne(array $data, int $id)` — `updateOrCreate`s the profile/address; an empty
  password is ignored (leave unchanged).
- `listVendorAdmins(int $vendorId, …)` — vendor-scoped pagination.
- `deleteOne(int $id)` — soft-remove via `VendorAdminRepository::deleteAccount()`
  (sets `deleted_by_user_at`); admin/vendor-portal `destroy` no longer hard-deletes
  (per `031` REQ-031-005, matching the self-service Auth path).
- `restoreVendorAdminAccount(int $id)` — calls `restoreAccount()` (clears
  `deleted_by_user_at`) + reactivates `is_active` (per `031` REQ-031-006).
- `toggleIsActive/deactivateAdmin`.
- `export/import/validateImport` — Excel import/export with a queued `ImportVendorAdminsJob`.

**`VendorRoleService`** — `getAllWithoutPagination`, CRUD, normalizes `permissions`
(clears it when `permission_type = all`).

**`VendorPermissionService`** — `getAllPermissions()` returns `core()->getVendorACL()`.

---

## RBAC

### `config/acl.php` — platform-admin tree (merged into `config('acl')`)

```
vendor-admins (sort 55): vendor-admins.show | create | update | destroy | export | import
vendor-roles  (sort 56): vendor-roles.show | create | update | destroy
```

### `config/vendor_acl.php` — vendor-portal tree (merged into `config('vendor-acl')`)

Surfaced by `core()->getVendorACL()`, consumed by the `VendorRole` permission editor.

```
my-vendor     (sort 10): my-vendor.show | update
vendor-staff  (sort 11): vendor-staff.show | create | update | destroy | export | import
vendor-roles  (sort 12): vendor-roles.show
```

### Permission middleware

The `vendorPermission:` alias (registered in `bootstrap/app.php`) maps to
`Modules\VendorAdmin\App\Http\Middleware\CheckPermission`, which resolves
`Auth::guard('vendor-api')->user()` and calls `hasPermission($permission)`. Per
`031` (REQ-031-004/009), permission-denied returns **HTTP 403** with a matching
`statusCode: 403` body (was a 401/403 mismatch) and the file declares
`strict_types=1`.

### Vendor-portal dual-scoping (Constitution Principle IV)

Per `031` (REQ-031-001), the entire `vendor-api` route group runs the shared
`Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` (built in
`specs/030-vendor-audit`), applied in `RouteServiceProvider::mapVendorApiRoutes()`.
It reads `X-Tenant-ID`, validates an `approved` `tenant_vendors` row for the exact
`(auth.vendor_id, tenant_id)` pair, and on missing/invalid/non-approved returns
**404 (never 403 — anti-enumeration)** before any controller runs; on success it
merges the resolved `tenant_id` into the request once. Because `vendor_admins`
has no `tenant_id` column by design, the tenant dimension here is gateway
enforcement (the vendor-identity dimension is already enforced by
`requireVendorOwnership()`).

---

## Access Rules

- A vendor admin can manage only their **own vendor's** staff/roles/profile.
- `vendor_id` is always resolved from `Auth::guard('vendor-api')->user()->vendor_id` —
  never the request body. Cross-vendor access → **404** (via `requireVendorOwnership()`).
- The `vendorPermission:vendor-staff.*` middleware gates staff mutations;
  `vendorPermission:my-vendor.update` gates the org profile.
- Platform admins (`admin-api`) manage vendor admins globally via the Admin surface.
- **Vendor-portal roles are vendor-isolated** (per `031` REQ-031-003): the portal
  role `index`/`listDropdown` force-filter by the acting vendor's `vendor_id`, `show`
  404s for a foreign vendor's role, and `role_id` submitted on store/update must
  belong to the acting vendor (422 otherwise). The Admin-surface role CRUD remains
  platform-wide by design (Platform Admin's global authority).
- **Delete/restore consistency** (per `031` REQ-031-005/006): admin/vendor-portal
  `destroy` soft-removes via `VendorAdminRepository::deleteAccount()` (sets
  `deleted_by_user_at`, row preserved) — matching the self-service Auth path.
  `restore-account` calls `restoreAccount()` (clears the marker) and reactivates
  `is_active`.

---

## API Surface (implemented)

### Admin surface (`api/admin/v1`, guard `admin-api`, `permission:` middleware)
```
# Vendor admins (global CRUD)
GET    /vendor-admins                       vendor-admins.index
GET    /vendor-admins/vendor/{vendorId}     vendor-admins.indexVendorAdmins
GET    /vendor-admins/{id}                  vendor-admins.show
POST   /vendor-admins                       vendor-admins.store
PUT    /vendor-admins/{id}                  vendor-admins.update
DELETE /vendor-admins/{id}                  vendor-admins.destroy
PUT    /vendor-admins/{id}/toggle-is-active vendor-admins.toggle-is-active
POST   /vendor-admins/{id}/restore-account  vendor-admins.restore-account
POST   /vendor-admins/export                vendor-admins.export
POST   /vendor-admins/import                vendor-admins.import
POST   /vendor-admins/import/validate       vendor-admins.import.validate

# Vendor roles (vendor-scoped CRUD; Astrotomic name/description translations)
GET    /vendor-roles/                       vendor-roles.index   ?search=&permissionType=&vendorId=
GET    /vendor-roles/all                    vendor-roles.all     ?search=&permissionType=&vendorId=
GET    /vendor-roles/{id}                   vendor-roles.show
POST   /vendor-roles/                       vendor-roles.store   { vendor_id, {locale}.name, {locale}.description?, permission_type, permissions[] }
PUT    /vendor-roles/{id}                   vendor-roles.update  { {locale}.name, {locale}.description?, permission_type, permissions[] }
DELETE /vendor-roles/{id}                   vendor-roles.destroy

# Permissions
GET    /vendor-permissions/                 vendor-permissions.index
```

### Vendor portal (`api/vendor/v1`, guard `vendor-api`, `vendorPermission:` middleware)

> **Dual-scoped (per `031`):** every vendor-portal route runs the shared
> `ResolveVendorTenantMiddleware`, so a valid, approved `X-Tenant-ID` workspace
> header is **required** — missing/invalid/non-approved → **404** before the
> controller. The vendor-portal role endpoints are additionally vendor-isolated
> (404 cross-vendor).

```
# Auth (implemented in Modules/Auth; login/OTP reset/profile/FCM/account)
POST   /auth/login                         { identity, password }
POST   /auth/logout                        POST /auth/refresh-token
GET    /auth/get-info                      POST /auth/update-info { name, email, password?, password_confirmation? }
POST   /me/change-password                 { old_password, password, password_confirmation }
POST   /me/update-fcm-token                { token }
DELETE /me/account                         (soft-delete self)
POST   /forgot-password                    { email }
POST   /resend-otp-code                    { email }
POST   /verify-otp-code                    { email, code }
POST   /reset-password                     { email, code, password, password_confirmation }

# Vendor staff (vendor-scoped CRUD; vendor_id from auth; 404 on cross-vendor)
GET    /vendor-staff/                       vendor-staff.index
POST   /vendor-staff/                       vendor-staff.store
GET    /vendor-staff/{id}                   vendor-staff.show
PUT    /vendor-staff/{id}                   vendor-staff.update
DELETE /vendor-staff/{id}                   vendor-staff.destroy
PUT    /vendor-staff/{id}/toggle-is-active  vendor-staff.toggle-is-active
POST   /vendor-staff/export                 vendor-staff.export
POST   /vendor-staff/import                 vendor-staff.import
POST   /vendor-staff/import/validate        vendor-staff.import.validate

# Vendor roles (GAP-002 writes; Astrotomic name/description; vendor-isolated → 404 cross-vendor)
GET    /vendor-roles/                       vendor-roles.index          ?search=&permissionType=
GET    /vendor-roles/list-dropdown          vendor-roles.listDropdown   ?search=&permissionType=
GET    /vendor-roles/{id}                   vendor-roles.show
POST   /vendor-roles/                       vendor-roles.store          { {locale}.name, {locale}.description?, permission_type, permissions[] }
PUT    /vendor-roles/{id}                   vendor-roles.update         { {locale}.name, {locale}.description?, permission_type, permissions[] }
DELETE /vendor-roles/{id}                   vendor-roles.destroy

# Permissions
GET    /permissions/                        permissions.index
```

---

## Events

Not yet implemented. Planned: `VendorAdminInvited`, `VendorAdminJoined`,
`VendorAdminSuspended`, `VendorAdminTenantSwitched` (see roadmap).

---

## TODOs

- [x] Implement vendor auth login/forgot/reset in the `Auth` module (Feature 003) — done.
- [ ] Invite acceptance flow with token hashing (`VendorAdminInvite`).
- [ ] Audit log entries for staff and role changes.
- [ ] Events + listeners for staff lifecycle.
