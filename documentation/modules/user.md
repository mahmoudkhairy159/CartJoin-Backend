# User Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\User`
**Guard**: `auth:api` (Sanctum)
**Route files**: `api.php` (user/buyer), `admin-api.php` (admin management), `tenant-api.php` (tenant management)

## Responsibility

Provides the user account base: registration, authentication, profile
management, social auth providers, OTP-based flows, notification preferences,
FCM tokens, import/export, and account lifecycle management.

Planned extension: **user addresses** — billing and shipping address management.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `User` | `users` | `tenant_id`, `name`, `email`, `phone`, `password`, `status`, `image` |
| `UserAuthProvider` | `user_auth_providers` | `user_id`, `provider`, `provider_id` |
| `OTP` | `user_o_t_ps` | `user_id`, `otp`, `type`, `expires_at` |
| `FcmToken` | `fcm_tokens` | `user_id`, `token`, `platform` |
| `UserNotificationSetting` | `user_notification_settings` | `user_id`, `tenant_id`, `channel`, `type`, `enabled` |
| `UserAddress` *(new)* | `user_addresses` | `tenant_id`, `user_id`, `label`, `first_name`, `last_name`, `phone`, `address_line_1`, `city_id`, `state_id`, `country_id`, `postal_code`, `is_default_billing`, `is_default_shipping` |

## Planned Extension: User Addresses

`user_addresses` provides billing and shipping address management for checkout:
- A user may have multiple addresses per tenant
- `is_default_billing` and `is_default_shipping` flags pre-fill checkout forms
- Address records reference Area module (country/state/city)
- Addresses are hard-deleted (no soft deletes are used anywhere in the platform)

## Active API Endpoints

```
// user surface
POST  /api/auth/register
POST  /api/auth/login
POST  /api/auth/logout
POST  /api/auth/forgot-password
POST  /api/auth/reset-password
GET   /api/auth/me
PUT   /api/profile
DELETE /api/account

GET|POST         /api/addresses
GET|PUT|DELETE   /api/addresses/{address}

GET   /api/notifications
POST  /api/notifications/{id}/read
PUT   /api/notification-settings

GET|POST         /api/support-tickets
GET              /api/support-tickets/{ticket}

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
