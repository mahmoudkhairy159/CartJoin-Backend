# Notification Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active (infra) — code-verified 2026-07-03. Consumed by other
> modules for delivery; also exposes the notification-inbox surfaces below.

**Namespace**: `Modules\Notification`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api` (no vendor surface yet)
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php` → prefix `/api/{surface}/v1/notifications`

## Responsibility

Manages notification infrastructure across all channels: database (in-app),
push (FCM), email (SMTP/Mailgun), and SMS. Provides topic subscriptions,
delivery records, template translations, and channel dispatch.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `NotificationTopic` | `notification_topics` | `key`, `name`, `type`, `identifier`, `is_system`, `is_active`, `metadata` |
| `SystemNotification` | `system_notifications` | `topic_id`, `user_id`, `user_type`, `type`, `target`, `channel`, `data`, `status`, `is_broadcast`, `recipients_count`, `sent_at`, `read_at` |
| `SystemNotificationTranslation` | `system_notification_translations` | `system_notification_id`, `locale`, `title`, `message` |
| `SystemNotificationUser` | `system_notification_users` | `system_notification_id`, `user_id`, `user_type`, `channel`, `status`, `read_at`, `sent_at` |
| `NotificationSubscription` | `notification_subscriptions` | `topic_id`, `subscriber_id`, `subscriber_type`, `channels`, `is_active`, `subscribed_at`, `unsubscribed_at` |
| `FcmToken` | `fcm_tokens` | `user_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |
| `TenantAdminFcmToken` | `tenant_admin_fcm_tokens` | `tenant_admin_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |
| `AdminFcmToken` | `admin_fcm_tokens` | `admin_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |

## Channels

| Channel | Driver | Use Case |
|---|---|---|
| `database` | Laravel notifications | In-app notification bell, dashboards |
| `push` | Firebase FCM | Mobile app alerts, order updates |
| `email` | Laravel Mail + SMTP/Mailgun | Order confirmations, receipts, password reset |
| `sms` | SMS provider (e.g. Twilio, Vonage) | OTP delivery, critical order alerts |

## Commerce Notification Types

| Type Key | Trigger | Recipients | Channels |
|---|---|---|---|
| `order.placed` | User completes checkout | User + Tenant admin | email, database, push |
| `order.confirmed` | Payment webhook succeeds | User | email, push |
| `order.status_changed` | Any order status transition | User | email, push |
| `order.cancelled` | Order cancelled | User | email, push |
| `shipment.dispatched` | Shipment status → dispatched | User | email, push, SMS |
| `shipment.delivered` | Shipment status → delivered | User | push |
| `payment.refunded` | Refund confirmed by provider | User | email, database |
| `inventory.low_stock` | Available stock ≤ threshold | Tenant admin | database, push |
| `contact.new_message` | New contact form submission | Tenant admin | database, push |
| `contact.replied` | Admin replies to contact | User | email |
| `vendor.approved` | Vendor status → approved | Vendor user | email |
| `flash_sale.starting` | FlashSale starts | Subscribed Users | push |
| `cart.abandoned` | Cart idle for configurable TTL | User | push (opt-in) |

## User Notification Preferences

Users control per-type opt-out via `user_notification_settings`.
Rules:
- Transactional notifications (`order.placed`, `order.confirmed`, `payment.refunded`)
  are **mandatory** — they cannot be opted out of
- Marketing notifications (`flash_sale.starting`, `cart.abandoned`) are opt-in

## Dispatch Pattern

Services fire domain events. Listeners pick up the event and dispatch a
queued notification job. The job uses the Notification module's dispatch service.

```
OrderConfirmed event
  → OnOrderConfirmedListener
    → SendOrderConfirmationEmailJob   (queue: default)
    → NotifyTenantAdminNewOrderJob    (queue: default)
```

## Database Tables

### `notification_topics`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `key` | varchar | unique; indexed |
| `name` | varchar | — |
| `description` | text | nullable |
| `type` | varchar | indexed (tenant, role, user_type, custom, system) |
| `identifier` | varchar | nullable; indexed |
| `is_system` | tinyint unsigned | default `0`; indexed |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `metadata` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(type, identifier)`

---

### `system_notifications`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `topic_id` | bigint unsigned | nullable; FK → notification_topics, set null; indexed |
| `user_id` | bigint unsigned | nullable (nullableMorphs) |
| `user_type` | varchar | nullable (nullableMorphs) |
| `type` | varchar | default `custom`; indexed |
| `target` | varchar | nullable; indexed |
| `channel` | varchar | default `database`; indexed |
| `data` | json | nullable |
| `status` | varchar | default `pending`; indexed |
| `is_broadcast` | tinyint unsigned | default `0`; indexed |
| `recipients_count` | integer | default `0`; indexed |
| `sent_at` | timestamp | nullable |
| `read_at` | timestamp | nullable; indexed |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(user_id, user_type)`, `INDEX(status, channel)`, `INDEX(is_broadcast, status)`

---

### `system_notification_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `system_notification_id` | bigint unsigned | FK → system_notifications, cascade |
| `locale` | varchar(10) | indexed |
| `title` | varchar | — |
| `message` | text | — |

Unique: `(system_notification_id, locale)`

---

### `system_notification_users`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `system_notification_id` | bigint unsigned | FK → system_notifications, cascade |
| `user_id` | bigint unsigned | indexed |
| `user_type` | varchar | indexed |
| `channel` | varchar | default `database`; indexed |
| `status` | varchar | default `pending`; indexed |
| `read_at` | timestamp | nullable; indexed |
| `sent_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(system_notification_id, user_id, user_type, channel)`. Indexes: `INDEX(user_id, user_type, read_at)`, `INDEX(user_id, user_type, status)`, `INDEX(system_notification_id, status)`

---

### `notification_subscriptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `topic_id` | bigint unsigned | FK → notification_topics, cascade |
| `subscriber_id` | bigint unsigned | nullable (nullableMorphs) |
| `subscriber_type` | varchar | nullable (nullableMorphs) |
| `channels` | json | nullable; preferred channels |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `subscribed_at` | timestamp | useCurrent |
| `unsubscribed_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(topic_id, subscriber_id, subscriber_type)`. Indexes: `INDEX(subscriber_id, subscriber_type)`, `INDEX(is_active, topic_id)`

---

### `fcm_tokens`

Created by the User module; updated by the Notification module to add device details.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `user_id` | bigint unsigned | nullable; FK → users, cascade |
| `token` | text | nullable (updated to text by Notification migration) |
| `device_id` | varchar | nullable; indexed |
| `device_type` | varchar | nullable; indexed |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tenant_admin_fcm_tokens`

Created by the Tenant module.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_admin_id` | bigint unsigned | nullable; FK → tenant_admins, cascade |
| `token` | text | nullable (updated to text by Notification migration) |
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

### `admin_fcm_tokens`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `admin_id` | bigint unsigned | nullable; FK → admins, cascade |
| `token` | text | — |
| `device_id` | varchar | nullable; indexed |
| `device_type` | varchar | nullable; indexed |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(admin_id, is_active)`, `INDEX(device_id, admin_id)`

---

## Active API Endpoints

Verified against the route files (2026-07-03).

### Admin (`admin-api` guard)

```
GET    /api/admin/v1/notifications                        index (management)
GET    /api/admin/v1/notifications/{id}                   show
PUT    /api/admin/v1/notifications/{id}                   update
DELETE /api/admin/v1/notifications/{id}                   destroy
POST   /api/admin/v1/notifications/{id}/mark-as-read      markAsRead
POST   /api/admin/v1/notifications/mark-all-as-read       markAllAsRead
GET    /api/admin/v1/notifications/statistics/overview    statistics
POST   /api/admin/v1/notifications/test                   test dispatch
POST   /api/admin/v1/notifications/send-notification      sendNotification
POST   /api/admin/v1/notifications/{id}/resend            reSendNotification
GET    /api/admin/v1/me/notifications                     own inbox
POST   /api/admin/v1/me/notifications/{id}/mark-as-read   own markAsRead
POST   /api/admin/v1/me/notifications/mark-all-as-read    own markAllAsRead
```

### Tenant (`tenant-api` guard) and User (`user-api` guard) — identical shape

```
GET    /api/{tenant|user}/v1/notifications                       inbox
GET    /api/{tenant|user}/v1/notifications/{id}                  show
POST   /api/{tenant|user}/v1/notifications/{id}/mark-as-read     markAsRead
POST   /api/{tenant|user}/v1/notifications/mark-all-as-read      markAllAsRead
GET    /api/{tenant|user}/v1/notifications/topics                topics list
GET    /api/{tenant|user}/v1/notifications/subscriptions         own subscriptions
POST   /api/{tenant|user}/v1/notifications/topics/subscribe      subscribe
POST   /api/{tenant|user}/v1/notifications/topics/unsubscribe    unsubscribe
```

> `Planned:` a vendor inbox surface (`vendor-api.php`) once vendor-facing
> commerce events (order routed, payout settled) start emitting notifications.

## Dependencies

None — Notification is base infrastructure. All commerce modules depend on it.
