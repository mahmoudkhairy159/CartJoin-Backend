# User Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\User`
**Guard**: `auth:user-api` (Sanctum)
**Route files**: `user-api.php` (user/buyer), `admin-api.php` (admin management), `tenant-api.php` (tenant management)

## Responsibility

Provides the user account base: registration, authentication, profile
management, social auth providers, OTP-based flows, notification preferences,
FCM tokens, import/export, and account lifecycle management.

Planned extension: **user addresses** — billing and shipping address management.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `User` | `users` | `tenant_id`, `name`, `username`, `email`, `phone`, `normalized_phone`, `pending_phone`, `password`, `type`, `is_active`, `blocked`, `image`, `login_attempts`, `last_failed_login_at`, `preferable_language`, `dark_mode`, `registered_from`, `last_login_at`, `verified_at`, `phone_verified_at`, `deleted_by_user_at`, `address_default_shipping`, `address_default_billing`, `created_by`, `updated_by` |
| `OTP` | `o_t_ps` | `user_id`, `otp`, `purpose`, `target_phone`, `attempts`, `max_attempts`, `expires_at`, `consumed_at` |
| `UserAuthProvider` | `user_auth_providers` | `user_id`, `provider`, `provider_id`, `provider_email`, `provider_token`, `provider_avatar` |
| `UserNotificationSetting` | `user_notification_settings` | `user_id`, `app_updates` |
| `UserAddress` | `user_addresses` | `tenant_id`, `user_id`, `type`, `phone`, `address`, `city_id`, `state_id`, `country_id`, `postal_code` |

## Database Tables

### `users`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | nullable |
| `username` | varchar | unique; indexed |
| `email` | varchar | unique; nullable; indexed |
| `phone` | varchar | unique; nullable |
| `normalized_phone` | varchar(14) | unique; nullable (added by migration) |
| `pending_phone` | varchar | nullable |
| `pending_phone_requested_at` | timestampTz | nullable |
| `password` | varchar | nullable |
| `type` | tinyint | indexed |
| `is_active` | tinyint | — |
| `blocked` | tinyint | — |
| `image` | text | nullable |
| `login_attempts` | integer unsigned | default `0`; indexed |
| `last_failed_login_at` | timestamp | nullable; indexed |
| `preferable_language` | varchar(10) | nullable; default `en` |
| `dark_mode` | tinyint unsigned | default `0` |
| `registered_from` | varchar(50) | nullable |
| `last_login_at` | timestampTz | nullable |
| `deleted_by_user_at` | timestamp | nullable; indexed |
| `verified_at` | timestampTz | nullable |
| `phone_verified_at` | timestampTz | nullable (added by migration) |
| `updated_by` | bigint unsigned | nullable; FK → admins, set null |
| `created_by` | bigint unsigned | nullable; FK → admins, set null |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `address_default_shipping` | bigint unsigned | nullable; soft ref (no FK) |
| `address_default_billing` | bigint unsigned | nullable; soft ref (no FK) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `username`, `email`, `phone`, `normalized_phone`. Indexes: `INDEX(type)`, `INDEX(is_active, type)`, `INDEX(login_attempts)`, `INDEX(last_failed_login_at)`, `INDEX(deleted_by_user_at)`

---

### `o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `purpose` | varchar(50) | nullable (added by migration) |
| `target_phone` | varchar(32) | nullable (added by migration) |
| `attempts` | smallint unsigned | default `0` (added by migration) |
| `max_attempts` | smallint unsigned | default `5` (added by migration) |
| `user_id` | bigint unsigned | FK → users, cascade |
| `expires_at` | timestamp | — |
| `consumed_at` | timestamp | nullable (added by migration) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(user_id, purpose, target_phone, expires_at)`

---

### `user_auth_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `user_id` | bigint unsigned | FK → users, cascade |
| `provider` | varchar | — |
| `provider_id` | varchar | — |
| `provider_email` | varchar | nullable |
| `provider_token` | varchar(512) | nullable |
| `provider_avatar` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `user_notification_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `app_updates` | tinyint | default `0` |
| `user_id` | bigint unsigned | FK → users, cascade |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `user_addresses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `type` | enum(home, work, other) | default `home` |
| `phone` | varchar | nullable |
| `address` | varchar | — |
| `city_id` | bigint unsigned | nullable; soft ref; indexed |
| `state_id` | bigint unsigned | nullable; soft ref; indexed |
| `country_id` | bigint unsigned | nullable; soft ref; indexed |
| `postal_code` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, user_id)`, `INDEX(city_id)`, `INDEX(state_id)`, `INDEX(country_id)`

---

## Active API Endpoints

```
// user surface
POST  /api/user/auth/register
POST  /api/user/auth/login
POST  /api/user/auth/logout
POST  /api/user/auth/forgot-password
POST  /api/user/auth/reset-password
GET   /api/user/auth/me
PUT   /api/user/profile
DELETE /api/user/account

GET|POST         /api/user/addresses
GET|PUT|DELETE   /api/user/addresses/{address}

GET   /api/user/notifications
POST  /api/user/notifications/{id}/read
PUT   /api/user/notification-settings

GET|POST         /api/user/support-tickets
GET              /api/user/support-tickets/{ticket}

// Admin surface
GET              /api/admin/users
GET|PUT|DELETE   /api/admin/users/{user}

// Tenant surface
GET              /api/tenant/users
GET|PUT|DELETE   /api/tenant/users/{user}
POST             /api/tenant/users/import
GET              /api/tenant/users/export
```

## Commerce Role of User Module

The `User` model anchors all user-owned commerce records:
- `user_id` on `wishlists`, `carts`, `orders`, `coupon_redemptions`, `contact_messages`
- `user_id` + `tenant_id` on `user_addresses`
- user-facing catalog browsing (public, no auth required)
- Order history and shipment tracking (auth required)

## Dependencies

`Core`, `Tenant`, `Notification`, `Area`
