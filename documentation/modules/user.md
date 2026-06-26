# User Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\User`
**Guard**: `auth:user-api` (JWT)
**Route files**: `user-api.php` (user/buyer), `admin-api.php` (admin management), `tenant-api.php` (tenant management)

## Responsibility

Provides the user account base: registration, authentication, profile management, social auth providers, OTP-based flows, notification preferences, FCM tokens, import/export, and account lifecycle management. Addresses are managed as a dedicated relationship via `user_addresses`.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `User` | `users` | `tenant_id`, `name`, `username`, `email`, `phone`, `normalized_phone`, `pending_phone`, `password`, `is_active`, `blocked`, `must_change_password`, `image`, `login_attempts`, `last_failed_login_at`, `preferable_language`, `dark_mode`, `registered_from`, `last_login_at`, `verified_at`, `phone_verified_at`, `deleted_by_user_at`, `created_by`, `updated_by` |
| `UserAddress` | `user_addresses` | `tenant_id`, `user_id`, `type`, `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code`, `is_default_shipping`, `is_default_billing` |
| `OTP` | `o_t_ps` | `user_id`, `otp`, `purpose`, `target_phone`, `attempts`, `max_attempts`, `expires_at`, `consumed_at` |
| `UserAuthProvider` | `user_auth_providers` | `user_id`, `provider`, `provider_id`, `provider_email`, `provider_token`, `provider_avatar` |


## Enums

| Enum | Namespace | Backing | Purpose |
|---|---|---|---|
| `LocaleEnum` | `Modules\BaseModule\App\Enums` | `string` | Preferred UI language for a user (`en`, `ar`, `fr`, …36 total) |
| `OtpPurpose` | `Modules\User\App\Enums` | `string` | Reason an OTP was issued (`register_verification`, `phone_verification`, `phone_change`, `password_reset`, `existing`) |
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
| `created_by_id` / `created_by_type` | morph | nullable — audit: which admin created |
| `updated_by_id` / `updated_by_type` | morph | nullable — audit: which admin last updated |
| `created_at` / `updated_at` | timestamp | — |

**Unique**: `username`, `email`, `phone`, `normalized_phone`
**Indexes**: `email`, `username`, `is_active`, `tenant_id`, `(is_active, tenant_id)`, `login_attempts`, `last_failed_login_at`, `deleted_by_user_at`, `(created_by_id, created_by_type)`, `(updated_by_id, updated_by_type)`

---

### `user_addresses`

Normalized address store. A user may have multiple addresses; `is_default_shipping` and `is_default_billing` flags replace the removed pointer columns that were previously on `users`.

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
| `is_default_shipping` | unsignedTinyInteger | default `0`; indexed with user_id |
| `is_default_billing` | unsignedTinyInteger | default `0`; indexed with user_id |
| `created_at` / `updated_at` | timestamp | — |

**Indexes**: `(tenant_id, user_id)`, `city_id`, `state_id`, `country_id`, `(user_id, is_default_shipping)`, `(user_id, is_default_billing)`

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
| `createdBy` | `createdBy($adminId)` | `where('created_by', $adminId)` |
| `updatedBy` | `updatedBy($adminId)` | `where('updated_by', $adminId)` |
| `deletedByUser` | `deletedByUser($v)` | `whereNotNull/Null('deleted_by_user_at')` |

## Active API Endpoints

```
// User surface
POST   /api/user/auth/register
POST   /api/user/auth/login
POST   /api/user/auth/logout
POST   /api/user/auth/forgot-password
POST   /api/user/auth/reset-password
GET    /api/user/auth/me
PUT    /api/user/profile
DELETE /api/user/account

GET|POST         /api/user/addresses
GET|PUT|DELETE   /api/user/addresses/{address}

GET    /api/user/notification-settings
PUT    /api/user/notification-settings

GET|POST         /api/user/support-tickets
GET              /api/user/support-tickets/{ticket}

// Admin surface
GET              /api/admin/users
POST             /api/admin/users
GET|PUT|DELETE   /api/admin/users/{user}
POST             /api/admin/users/{user}/toggle-status
POST             /api/admin/users/{user}/restore
GET              /api/admin/users/export
POST             /api/admin/users/import
POST             /api/admin/users/import/validate

// Tenant surface
GET              /api/tenant/users
POST             /api/tenant/users
GET|PUT|DELETE   /api/tenant/users/{user}
POST             /api/tenant/users/import
GET              /api/tenant/users/export
POST             /api/tenant/users/import/validate
```

## Design Decisions

- **Address normalization**: User addresses live entirely in `user_addresses`. The `users` table holds no address columns. Default shipping/billing is signalled by `unsignedTinyInteger` flags (0/1) on the address row, enforced via `UserAddress::setAsDefaultShipping()` / `setAsDefaultBilling()` which unset all other rows for the same user first. Address classification (`type`) is a `tinyInteger` column cast to the `UserAddressType` enum.
- **Phone normalization**: Phones are stored in E.164 format in both `phone` and `normalized_phone`. The latter is used for unique-lookup; `phone` is the display value. Pending phone changes flow through `pending_phone` + OTP confirmation.
- **Soft self-delete**: `deleted_by_user_at` lets a user delete their own account without a hard delete. Admins can restore it.
- **Audit trail**: `created_by` / `updated_by` are nullable morphs populated by `UserObserver` on admin-api actions.
- **`must_change_password`**: Set to `1` when an admin creates a user with a temporary password. Cleared after the user resets their own password.
- **`preferable_language`**: Stored as a MySQL `ENUM` column backed by `LocaleEnum` (36 locales). The column enforces valid values at DB level; the model casts it to `LocaleEnum` for type-safe access including `label()`, `nativeLabel()`, and `isRtl()`.

## Commerce Role of User Module

The `User` model anchors all user-owned commerce records:
- `user_id` on `wishlists`, `carts`, `orders`, `coupon_redemptions`, `contact_messages`
- `user_id` + `tenant_id` on `user_addresses`, `order_addresses`
- User-facing catalog browsing (public, no auth required)
- Order history and shipment tracking (auth required)

## Dependencies

`BaseModule` (LocaleEnum), `Core`, `Tenant`, `Notification`, `Area`
