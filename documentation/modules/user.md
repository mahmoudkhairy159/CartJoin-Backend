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
| `User` | `users` | `tenant_id`, `name`, `username`, `email`, `phone`, `normalized_phone`, `pending_phone`, `password`, `type`, `is_active`, `blocked`, `must_change_password`, `image`, `login_attempts`, `last_failed_login_at`, `preferable_language`, `dark_mode`, `registered_from`, `last_login_at`, `verified_at`, `phone_verified_at`, `deleted_by_user_at`, `created_by`, `updated_by` |
| `UserAddress` | `user_addresses` | `tenant_id`, `user_id`, `type`, `label`, `phone`, `address`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code`, `is_default_shipping`, `is_default_billing` |
| `OTP` | `o_t_ps` | `user_id`, `otp`, `purpose`, `target_phone`, `attempts`, `max_attempts`, `expires_at`, `consumed_at` |
| `UserAuthProvider` | `user_auth_providers` | `user_id`, `provider`, `provider_id`, `provider_email`, `provider_token`, `provider_avatar` |
| `UserNotificationSetting` | `user_notification_settings` | `user_id`, `app_updates` |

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
| `must_change_password` | boolean | default `false` — force reset on next login |
| `image` | text | nullable |
| `preferable_language` | varchar(10) | nullable; default `en` |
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
**Indexes**: `is_active`, `login_attempts`, `last_failed_login_at`, `deleted_by_user_at`, `(created_by_id, created_by_type)`, `(updated_by_id, updated_by_type)`

---

### `user_addresses`

Normalized address store. A user may have multiple addresses; `is_default_shipping` and `is_default_billing` flags replace the removed `address_default_shipping`/`address_default_billing` pointer columns that were previously on `users`.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `type` | enum(home, work, other) | default `home` |
| `label` | varchar | nullable — custom label e.g. "Office" |
| `phone` | varchar | nullable — contact phone for this address |
| `address` | varchar | full address line |
| `latitude` | decimal(10,7) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `city_id` | bigint unsigned | nullable; soft ref; indexed |
| `state_id` | bigint unsigned | nullable; soft ref; indexed |
| `country_id` | bigint unsigned | nullable; soft ref; indexed |
| `postal_code` | varchar | nullable |
| `is_default_shipping` | boolean | default `false`; indexed with user_id |
| `is_default_billing` | boolean | default `false`; indexed with user_id |
| `created_at` / `updated_at` | timestamp | — |

**Indexes**: `(tenant_id, user_id)`, `city_id`, `state_id`, `country_id`, `(user_id, is_default_shipping)`, `(user_id, is_default_billing)`

---

### `o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `user_id` | bigint unsigned | FK → users, cascade |
| `purpose` | varchar(50) | nullable — e.g. `phone_change`, `login` |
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
| `app_updates` | tinyint | default `0` |
| `created_at` / `updated_at` | timestamp | — |

---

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

- **Address normalization**: User addresses live entirely in `user_addresses`. The `users` table holds no address columns. Default shipping/billing is signalled by boolean flags on the address row, enforced via `UserAddress::setAsDefaultShipping()` / `setAsDefaultBilling()` which unset all other rows for the same user first.
- **Phone normalization**: Phones are stored in E.164 format in both `phone` and `normalized_phone`. The latter is used for unique-lookup; `phone` is the display value. Pending phone changes flow through `pending_phone` + OTP confirmation.
- **Soft self-delete**: `deleted_by_user_at` lets a user delete their own account without a hard delete. Admins can restore it.
- **Audit trail**: `created_by` / `updated_by` are nullable morphs populated by `UserObserver` on admin-api actions.
- **`must_change_password`**: Set to `true` when an admin creates a user with a temporary password. Cleared after the user resets their own password.

## Commerce Role of User Module

The `User` model anchors all user-owned commerce records:
- `user_id` on `wishlists`, `carts`, `orders`, `coupon_redemptions`, `contact_messages`
- `user_id` + `tenant_id` on `user_addresses`, `order_addresses`
- User-facing catalog browsing (public, no auth required)
- Order history and shipment tracking (auth required)

## Dependencies

`Core`, `Tenant`, `Notification`, `Area`
