# Notification Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Dispatch Architecture

```mermaid
sequenceDiagram
  participant Service
  participant Event
  participant Listener
  participant Job
  participant NotifModule as Notification Module
  participant Channel

  Service->>Event: fire(OrderConfirmed)
  Event->>Listener: OnOrderConfirmedListener::handle()
  Listener->>Job: dispatch SendOrderConfirmationEmailJob (queue: default)
  Listener->>Job: dispatch NotifyTenantAdminNewOrderJob (queue: default)
  Job->>NotifModule: NotificationService::send(user, type, data)
  NotifModule->>NotifModule: Create notification record + translations
  NotifModule->>Job: dispatch channel delivery job
  Job->>Channel: email / push / SMS / database
  Channel-->>Job: delivery result
  Job->>NotifModule: update delivery status
```

## Commerce Notification Triggers

| Domain Event | Notification Type | Recipients | Channels |
|---|---|---|---|
| `OrderPlaced` | `order.placed` | Customer + Tenant admin | email, database, push |
| `OrderConfirmed` | `order.confirmed` | Customer | email, push |
| `OrderStatusChanged` | `order.status_changed` | Customer | email, push |
| `OrderCancelled` | `order.cancelled` | Customer | email, push |
| `OrderDelivered` | `order.delivered` | Customer | push |
| `PaymentSucceeded` | — | (via OrderConfirmed) | — |
| `RefundProcessed` | `payment.refunded` | Customer | email, database |
| `ShipmentCreated` | `shipment.created` | Customer | email, push |
| `ShipmentStatusUpdated` (dispatched) | `shipment.dispatched` | Customer | email, push, SMS |
| `ShipmentDelivered` | `shipment.delivered` | Customer | push |
| `LowStockThresholdReached` | `inventory.low_stock` | Tenant admin | database, push |
| `NewContactMessage` | `contact.new_message` | Tenant admin | database, push |
| `ContactMessageReplied` | `contact.replied` | Customer | email |
| `VendorApproved` | `vendor.approved` | Vendor user | email |
| `FlashSaleStarted` | `flash_sale.starting` | Subscribed customers | push |

## Customer Opt-Out Rules

| Notification Type | Opt-out Allowed? |
|---|---|
| `order.placed`, `order.confirmed` | **No** — mandatory transactional |
| `payment.refunded`, `shipment.dispatched` | **No** — mandatory transactional |
| `order.status_changed`, `shipment.delivered` | Yes — customer can disable |
| `flash_sale.starting`, `cart.abandoned` | Yes — marketing, opt-in only |

Customer preferences stored in `user_notification_settings`:
`(tenant_id, user_id, notification_type, channel, enabled)`.

## Notification Template Structure

Each notification type has translations per locale:
```
notification_topics:
  key = 'order.confirmed'
  is_subscribable = false

notification_translations:
  topic_id = ?
  locale = 'en'
  title = 'Order Confirmed'
  body = 'Your order #{order_number} has been confirmed.'

notification_translations:
  topic_id = ?
  locale = 'ar'
  title = 'تم تأكيد الطلب'
  body = 'تم تأكيد طلبك رقم #{order_number}.'
```

## Queuing Strategy

All notification dispatch is async:
- `SendOrderConfirmationEmailJob` → `default` queue
- `SendPushNotificationJob` → `default` queue
- `SendSmsJob` → `default` queue (or `critical` for COD delivery SMS)

Workers must be running for notifications to deliver.
Failed notification jobs retry 3 times with exponential backoff.
Permanently failed jobs go to the dead-letter queue for review.
