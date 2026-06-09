# Notification Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Notification`
**Route files**: `admin-api.php`, `tenant-api.php`, `api.php`

## Responsibility

Manages notification infrastructure across all channels: database (in-app),
push (FCM), email (SMTP/Mailgun), and SMS. Provides topic subscriptions,
delivery records, template translations, and channel dispatch.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `NotificationTopic` | `notification_topics` | `key`, `is_active`, `is_subscribable` |
| `NotificationSubscription` | `notification_subscriptions` | `user_id`, `topic_id`, `channel`, `enabled` |
| `Notification` | `notifications` | `type`, `title`, `body`, `data`, `notifiable_id`, `notifiable_type` |
| `NotificationUser` | `notification_users` | `notification_id`, `user_id`, `read_at`, `status` |
| `NotificationTranslation` | `notification_translations` | `notification_id`, `locale`, `title`, `body` |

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
| `order.placed` | Customer completes checkout | Customer + Tenant admin | email, database, push |
| `order.confirmed` | Payment webhook succeeds | Customer | email, push |
| `order.status_changed` | Any order status transition | Customer | email, push |
| `order.cancelled` | Order cancelled | Customer | email, push |
| `shipment.dispatched` | Shipment status → dispatched | Customer | email, push, SMS |
| `shipment.delivered` | Shipment status → delivered | Customer | push |
| `payment.refunded` | Refund confirmed by provider | Customer | email, database |
| `inventory.low_stock` | Available stock ≤ threshold | Tenant admin | database, push |
| `contact.new_message` | New contact form submission | Tenant admin | database, push |
| `contact.replied` | Admin replies to contact | Customer | email |
| `vendor.approved` | Vendor status → approved | Vendor user | email |
| `flash_sale.starting` | FlashSale starts | Subscribed customers | push |
| `cart.abandoned` | Cart idle for configurable TTL | Customer | push (opt-in) |

## Customer Notification Preferences

Customers control per-type opt-out via `user_notification_settings`.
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

## Dependencies

None — Notification is base infrastructure. All commerce modules depend on it.
