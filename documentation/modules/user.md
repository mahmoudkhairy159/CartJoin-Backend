# User Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL).

**Namespace**: `Modules\User`
**Guards**: `user-api` (user profile surface), `admin-api` (platform moderation), `tenant-api` (tenant-scoped management) — all JWT.
**Route files**: `user-api.php`, `admin-api.php`, `tenant-api.php` (all under `/v1`)
**Layering**: `Controller → UserServiceInterface → UserService → UserRepository → User` (extends `BaseService` / `CustomBaseRepository` for shared CRUD, export/import, and query helpers).
**Permissions**: platform RBAC in `config/acl.php` (`users.*`); tenant RBAC in `config/tenant_acl.php` (same keys, enforced via the `tenantPermission` middleware).

## Responsibility

Provides the user account base: profile management, notification preferences, FCM tokens, import/export, and account lifecycle management. Addresses are managed as a dedicated relationship via `user_addresses`. **Authentication, registration, OTP, password reset, and social login are owned by the Auth module** (`Modules\Auth`) and operate on the `User` model defined here.

> **Address ownership (decision 2026-07):** there is **no standalone Address
> module**. Each owning module manages its own address tables: user address
> books live here (`user_addresses`), branch addresses in Tenant
> (`branch_addresses`), vendor addresses in Vendor (`vendor_addresses`).
> `Planned:` at checkout, the Order module will copy the selected
> `UserAddress` into an immutable `order_addresses` snapshot (no FK back to
> the address book — later edits never affect placed orders). Address area
> IDs (`country_id`/`state_id`/`city_id`) must validate against active Area
> records; phones are stored E.164-normalized via the same `PhoneNormalizer`
> used by Auth.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `User` | `users` | `tenant_id`, `name`, `username`, `email`, `phone`, `normalized_phone`, `pending_phone`, `pending_phone_requested_at`, `password`, `is_active`, `blocked`, `must_change_password`, `image`, `login_attempts`, `last_failed_login_at`, `preferable_language`, `dark_mode`, `registered_from`, `last_login_at`, `verified_at`, `phone_verified_at`, `deleted_by_user_at`, `default_shipping_address_id`, `default_billing_address_id`, `created_by_id`/`created_by_type` (morph), `updated_by_id`/`updated_by_type` (morph) |
| `UserAddress` | `user_addresses` | `tenant_id`, `user_id`, `type`, `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code` |
| `OTP` | `o_t_ps` | `user_id`, `otp`, `purpose`, `target_phone`, `attempts`, `max_attempts`, `expires_at`, `consumed_at` |
| `UserAuthProvider` | `user_auth_providers` | `user_id`, `provider`, `provider_id`, `provider_email`, `provider_token`, `provider_avatar` |
| `FcmToken` | `fcm_tokens` | `user_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |


## Enums

| Enum | Namespace | Backing | Purpose |
|---|---|---|---|
| `LocaleEnum` | `Modules\BaseModule\App\Enums` | `string` | Preferred UI language for a user (`en`, `ar`, `fr`, …36 total) |
| `OtpPurpose` | `Modules\Auth\App\Enums` | `string` | Reason an OTP was issued (`register_verification`, `phone_verification`, `phone_change`, `password_reset`, `existing`) — **owned by the Auth module** |
| `UserAddressType` | `Modules\User\App\Enums` | `int` | Classifies a `user_addresses` row (`HOME=1`, `WORK=2`, `OTHER=3`) |

### `LocaleEnum` — selected cases

| Case | Value | RTL |
|---|---|---|
| `English` | `en` | — |
| `Arabic` | `ar` | ✓ |
| `French` | `fr` | — |
| `German` | `de` | — |
| `Spanish` | `es` | — |
| `Chinese` | `zh` | — |
| `Hebrew` | `he` | ✓ |
| `Persian` | `fa` | ✓ |
| `Urdu` | `ur` | ✓ |
| *(28 more)* | … | — |

**Helper methods**: `default()`, `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`, `label()`, `nativeLabel()`, `isRtl()`

**Model cast** (`User`):
```php
'preferable_language' => LocaleEnum::class,
```

## Database Tables

### `users`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | nullable |
| `username` | varchar | unique |
| `email` | varchar | unique; nullable |
| `phone` | varchar | unique; nullable |
| `normalized_phone` | varchar(14) | unique; nullable — E.164 canonical form |
| `pending_phone` | varchar | nullable — phone awaiting OTP confirmation |
| `pending_phone_requested_at` | timestampTz | nullable |
| `password` | varchar | nullable (social-auth users may have none) |
| `is_active` | tinyint | default `1` |
| `blocked` | tinyint | default `0` |
| `must_change_password` | tinyint | default `0` — force reset on next login |
| `image` | text | nullable |
| `preferable_language` | enum(`LocaleEnum`) | default `en`; cast to `LocaleEnum` |
| `dark_mode` | tinyint unsigned | default `0` |
| `registered_from` | varchar(50) | nullable — e.g. `web`, `mobile`, `google` |
| `login_attempts` | int unsigned | default `0`; indexed |
| `last_failed_login_at` | timestamp | nullable; indexed |
| `last_login_at` | timestampTz | nullable |
| `verified_at` | timestampTz | nullable |
| `phone_verified_at` | timestampTz | nullable |
| `deleted_by_user_at` | timestamp | nullable; indexed — soft self-delete |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `default_shipping_address_id` | bigint unsigned | nullable; soft ref → user_addresses.id; indexed — the user's default shipping address |
| `default_billing_address_id` | bigint unsigned | nullable; soft ref → user_addresses.id; indexed — the user's default billing address |
| `created_by_id` / `created_by_type` | morph | nullable — audit: which admin created |
| `updated_by_id` / `updated_by_type` | morph | nullable — audit: which admin last updated |
| `created_at` / `updated_at` | timestamp | — |

**Unique**: `username`, `email`, `phone`, `normalized_phone`
**Indexes**: `email`, `username`, `is_active`, `tenant_id`, `(is_active, tenant_id)`, `login_attempts`, `last_failed_login_at`, `deleted_by_user_at`, `default_shipping_address_id`, `default_billing_address_id`, `(created_by_id, created_by_type)`, `(updated_by_id, updated_by_type)`

---

### `user_addresses`

Normalized address store. A user may have multiple addresses. Defaults are not stored on this table — each row is plain address data; the default shipping/billing selection lives as pointer columns on `users` (`default_shipping_address_id` / `default_billing_address_id`).

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `type` | tinyint(`UserAddressType`) | default `HOME` (1); cast to `UserAddressType` |
| `label` | varchar | nullable — custom label e.g. "Office" |
| `phone` | varchar | nullable — contact phone for this address |
| `address` | varchar | full address line |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `city_id` | bigint unsigned | nullable; soft ref; indexed |
| `state_id` | bigint unsigned | nullable; soft ref; indexed |
| `country_id` | bigint unsigned | nullable; soft ref; indexed |
| `postal_code` | varchar | nullable |
| `created_at` / `updated_at` | timestamp | — |

**Indexes**: `(tenant_id, user_id)`, `city_id`, `state_id`, `country_id`

---

### `o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `user_id` | bigint unsigned | FK → users, cascade |
| `purpose` | varchar(50) | nullable — see `OtpPurpose` enum |
| `target_phone` | varchar(32) | nullable — phone this OTP was sent to |
| `attempts` | smallint unsigned | default `0` |
| `max_attempts` | smallint unsigned | default `5` |
| `expires_at` | timestamp | — |
| `consumed_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

**Indexes**: `(user_id, purpose, target_phone, expires_at)`

---

### `user_auth_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `user_id` | bigint unsigned | FK → users, cascade |
| `provider` | varchar | — e.g. `google`, `facebook` |
| `provider_id` | varchar | — |
| `provider_email` | varchar | nullable |
| `provider_token` | varchar(512) | nullable |
| `provider_avatar` | varchar | nullable |
| `created_at` / `updated_at` | timestamp | — |

---

### `user_notification_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `user_id` | bigint unsigned | FK → users, cascade |
| `created_at` / `updated_at` | timestamp | — |

---

## Service / Repository

| Class | Responsibility |
|---|---|
| `UserServiceInterface` / `UserService` | Extends `BaseServiceInterface`. Owns user profile/lifecycle: `updateUserImage`, `updateUserLanguage`, `deleteUserAccount`, `restoreUserAccount`, `toggleIsActive`, `verify`, `setFcmToken`, `updateUserLastLoginAt`, `getAllTenantUsers`. Overrides `findOneById`/`deleteOne` (returns `bool`, throws `ModelNotFoundException` for 404 mapping) and `export`/`import`/`validateImport` (Excel, chunked, dispatched via `ImportUsersJob`). |
| `UserRepository` | Extends `CustomBaseRepository`. Model: `User`. Implements `findByIdentity`, `findByPhone`, `getAllTenantUsers` (explicit `where('tenant_id', ...)`), `verify`, `updatePassword`, `restoreUserAccount`, `setFcmToken`, `updateUserLastLoginAt`, `toggleIsActive`, `updateUserImage`, `updateUserLanguage`. |
| `OtpRepository` | Model: `OTP`. Used by the **Auth** module's `OtpService`. |
| `UserObserver` | On `creating`: generates a unique `username` if missing and normalizes `phone` → `normalized_phone`. On `updating`: re-normalizes when `phone` changes. |

> **Note:** Phone change (request → OTP → confirm) is **not** implemented here. It lives in `Modules\Auth\App\Services\User\OtpService` using `OtpPurpose::PhoneChange`. The User module deliberately exposes no `requestPhoneChange` / `confirmPhoneChange` methods to avoid duplicating the centralized OTP flow.

---

## Form Requests

### Admin — `StoreUserRequest`

| Field | Rules |
|---|---|
| `name` | required, string, min:6, max:256 |
| `username` | nullable, string, min:6, max:256, unique:users |
| `email` | nullable, email, unique:users |
| `phone` | required, E.164 regex, unique:users |
| `password` | required, string, min:8, max:256, confirmed, complexity regex |
| `is_active` | required, integer, in:0,1 |
| `blocked` | required, integer, in:0,1 |
| `image` | nullable, file, mimes:jpg,jpeg,png,gif, max:10 MB |
| `tenant_id` | required, integer, exists:tenants |

`passedValidation()` normalizes the phone to E.164, sets `normalized_phone`, stamps `phone_verified_at = now()`, and forces `must_change_password = 1`.

### Admin — `UpdateUserRequest`

| Field | Rules |
|---|---|
| `name` | nullable, string, min:3, max:255 |
| `email` | sometimes, nullable, email, max:255, unique:users (ignore current) |
| `phone` | required, E.164 regex, unique:users (ignore current) |
| `password` | nullable, string, min:8, max:256, confirmed, complexity regex |
| `is_active` | required, integer, in:0,1 |
| `blocked` | required, integer, in:0,1 |
| `image` | nullable, file, mimes:jpg,jpeg,png,gif, max:10 MB |
| `tenant_id` | required, integer, exists:tenants |

`prepareForValidation()` coerces an empty-string `email` to `null` before validation.

## Filters (`UserFilter`)

| Query param | Method | Behaviour |
|---|---|---|
| `search` | `search($q)` | LIKE on `email`, `name`, `username`, `phone`; address line; tenant name/slug/code/email/phone |
| `isActive` | `isActive($v)` | `where('is_active', $v)` |
| `blocked` | `blocked($v)` | `where('blocked', $v)` |
| `tenantId` | `tenantId($v)` | `where('tenant_id', $v)` |
| `verified` | `verified($v)` | `whereNotNull/Null('verified_at')` |
| `createdBetween` | `createdBetween([$from,$to])` | `whereBetween('created_at', ...)` |
| `createdBy` | `createdBy($adminId)` | `where('created_by_id', $adminId)` — targets the audit morph column |
| `updatedBy` | `updatedBy($adminId)` | `where('updated_by_id', $adminId)` — targets the audit morph column |
| `deletedByUser` | `deletedByUser($v)` | `whereNotNull/Null('deleted_by_user_at')` |

## Active API Endpoints

All routes are prefixed `/v1` (e.g. `/api/admin/v1/users`). The user surface
groups profile actions under `/me`. Auth, OTP, password reset, and social login
live in the **Auth** module; the User module owns the profile/lifecycle actions
below.

```
// User surface (auth:user-api) — Modules/User/routes/user-api.php
GET    /api/user/v1/me/get                  profile (also stamps last_login_at)
POST   /api/user/v1/me/update               update name/phone
POST   /api/user/v1/me/update-image         upload profile image
POST   /api/user/v1/me/update-language      set preferable_language
POST   /api/user/v1/me/update-preferences   UI preferences
// account self-delete + FCM tokens are handled via the Auth module surface

// Admin surface (auth:admin-api, RBAC via acl.php) — Modules/User/routes/admin-api.php
GET              /api/admin/v1/users
GET              /api/admin/v1/users/list-dropdown
GET              /api/admin/v1/users/tenant/{tenantId}   users of one tenant
GET              /api/admin/v1/users/{id}
POST             /api/admin/v1/users
PUT              /api/admin/v1/users/{id}
DELETE           /api/admin/v1/users/{id}
POST             /api/admin/v1/users/{id}/toggle-is-active
POST             /api/admin/v1/users/{id}/restore-account
POST             /api/admin/v1/users/export
POST             /api/admin/v1/users/import
POST             /api/admin/v1/users/import/validate

// Tenant surface (auth:tenant-api, RBAC via tenant_acl.php) — Modules/User/routes/tenant-api.php
GET              /api/tenant/v1/users                       (auto-scoped to tenant_id)
GET              /api/tenant/v1/users/list-dropdown
GET              /api/tenant/v1/users/tenant/{tenantId}     (guarded: own tenant only)
GET              /api/tenant/v1/users/{id}
POST             /api/tenant/v1/users
PUT              /api/tenant/v1/users/{id}
DELETE           /api/tenant/v1/users/{id}
POST             /api/tenant/v1/users/{id}/toggle-is-active
POST             /api/tenant/v1/users/export
POST             /api/tenant/v1/users/import
POST             /api/tenant/v1/users/import/validate
```

> **Tenant isolation:** every Tenant-surface read/write resolves `tenant_id`
> from the authenticated tenant admin and scopes all queries with
> `where('tenant_id', ...)`. A request for a user that does not belong to the
> caller's tenant returns **404, never 403** (existence is never leaked).
> `ModelNotFoundException` from `UserService::findOneById()` is mapped to 404.

## Design Decisions

- **Address normalization**: User addresses live entirely in `user_addresses`; the `users` table itself holds no address *data* columns — only two pointer columns, `default_shipping_address_id` and `default_billing_address_id`, that reference `user_addresses.id`. Defaults are therefore single pointers on the user rather than per-row flags: making an address the default simply overwrites that one column, so the "exactly one default shipping and one default billing address per user" invariant is **structural** (one column cannot point at two rows). Selection is performed via `UserAddress::setAsDefaultShipping()` / `setAsDefaultBilling()`, which update the pointer on the owning user. The pointers are soft references (nullable `unsignedBigInteger`, indexed, no FK constraint) to match the existing soft-ref convention for `city_id`/`state_id`/`country_id` and to avoid a circular FK between `users` and `user_addresses`. Address classification (`type`) is a `tinyInteger` column cast to the `UserAddressType` enum.
- **Phone normalization**: Phones are stored in E.164 format in both `phone` and `normalized_phone`. The latter is used for unique-lookup; `phone` is the display value. `UserObserver` normalizes `phone` on `creating`/`updating` and writes `normalized_phone` alongside it. Pending phone **change** (request → OTP → confirm) is owned by the **Auth** module (`OtpService` + `OtpPurpose::PhoneChange`); the User module exposes no phone-change methods of its own.
- **Soft self-delete**: `deleted_by_user_at` lets a user delete their own account without a hard delete. Platform admins can restore it via `POST /api/admin/v1/users/{id}/restore-account`.
- **Audit trail**: `created_by` / `updated_by` are **polymorphic** (`nullableMorphs(...)` → `created_by_id` + `created_by_type`, and `updated_by_id` + `updated_by_type`) because the actor may be a platform admin, a tenant admin, or a system process. The `User` model exposes them as `createdBy()` / `updatedBy()` `morphTo()` relations. `UserFilter` exposes them through the `createdBy` / `updatedBy` query params, which map onto the `*_id` columns.
- **`must_change_password`**: Set to `1` when an admin creates a user with a temporary password (`StoreUserRequest::passedValidation()`). Cleared after the user resets their own password (`UserRepository::updatePassword()`).
- **`preferable_language`**: Stored as a MySQL `ENUM` column backed by `LocaleEnum` (36 locales). The column enforces valid values at DB level; the model casts it to `LocaleEnum` for type-safe access including `label()`, `nativeLabel()`, and `isRtl()`