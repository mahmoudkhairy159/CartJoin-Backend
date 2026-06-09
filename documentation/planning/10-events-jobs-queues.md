# 10 — Events, Jobs & Queues

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Queue Configuration

Use named queues to control priority and worker allocation:

| Queue Name | Priority | Purpose |
|---|---|---|
| `critical` | Highest | Inventory reservations, payment processing |
| `default` | Normal | Order notifications, email, push |
| `exports` | Low | CSV/Excel exports, report generation |
| `imports` | Low | CSV/Excel imports |
| `maintenance` | Lowest | Cleanup jobs, snapshot generation |

Configure in `config/queue.php` using Redis as the driver (recommended).
Workers: `php artisan queue:work --queue=critical,default,exports,imports,maintenance`

---

## Domain Events

### Order Events
| Event | Fired When | Payload |
|---|---|---|
| `OrderPlaced` | Cart checkout completes, order created | order_id, tenant_id, user_id |
| `OrderConfirmed` | Payment webhook confirms payment | order_id, payment_id |
| `OrderStatusChanged` | Any order status transition | order_id, from_status, to_status, actor |
| `OrderCancelled` | Order cancelled (any reason) | order_id, reason, actor |
| `OrderDelivered` | Order marked delivered | order_id |
| `OrderPaymentFailed` | Payment webhook reports failure | order_id, payment_intent_id |

### Payment Events
| Event | Fired When | Payload |
|---|---|---|
| `PaymentSucceeded` | Payment confirmed via webhook | payment_id, order_id, amount |
| `PaymentFailed` | Payment failure confirmed | payment_intent_id, order_id |
| `RefundInitiated` | Refund request submitted | refund_id, order_id, amount |
| `RefundProcessed` | Refund confirmed via webhook | refund_id, order_id |

### Inventory Events
| Event | Fired When | Payload |
|---|---|---|
| `StockReserved` | Inventory reservation created | variant_id, quantity, reservation_id |
| `StockReleased` | Reservation released (timeout/cancel) | variant_id, quantity, reservation_id |
| `StockConfirmed` | Reservation converted to sale | variant_id, quantity, order_id |
| `StockAdjusted` | Manual stock adjustment applied | adjustment_id, tenant_id |
| `LowStockThresholdReached` | Balance drops below threshold | variant_id, current_qty, threshold |

### Catalog Events
| Event | Fired When | Payload |
|---|---|---|
| `ProductPublished` | Product status → active | product_id, tenant_id |
| `ProductUnpublished` | Product status → inactive | product_id, tenant_id |
| `FlashSaleStarted` | FlashSale starts (scheduled) | flash_sale_id, tenant_id |
| `FlashSaleEnded` | FlashSale ends (scheduled) | flash_sale_id, tenant_id |

### Shipping Events
| Event | Fired When | Payload |
|---|---|---|
| `ShipmentCreated` | Shipment record created for order | shipment_id, order_id |
| `ShipmentStatusUpdated` | Shipment status transitions | shipment_id, from_status, to_status |
| `ShipmentDelivered` | Shipment delivered | shipment_id, order_id |

### Vendor Events
| Event | Fired When | Payload |
|---|---|---|
| `VendorApproved` | Vendor status → approved | vendor_id, tenant_id |
| `VendorSuspended` | Vendor status → suspended | vendor_id, tenant_id |

---

## Event Listeners

| Event | Listener | Queue | Action |
|---|---|---|---|
| `OrderPlaced` | `SendOrderConfirmationEmail` | default | Email to customer |
| `OrderPlaced` | `NotifyTenantAdminNewOrder` | default | DB + push notification |
| `OrderPlaced` | `ReserveInventoryForOrder` | critical | Already done in checkout; verify reservations |
| `OrderConfirmed` | `ConfirmInventoryReservations` | critical | Convert reservations to confirmed sales |
| `OrderConfirmed` | `ConfirmCouponRedemption` | default | Mark coupon_redemption confirmed |
| `OrderConfirmed` | `SendOrderPaidEmail` | default | Email to customer |
| `OrderCancelled` | `ReleaseInventoryReservations` | critical | Release reserved stock |
| `OrderCancelled` | `ReleaseCouponRedemption` | default | Decrement used_count |
| `OrderCancelled` | `InitiateRefundIfPaid` | default | Auto-trigger refund if payment was captured |
| `OrderDelivered` | `SendDeliveryConfirmationEmail` | default | Email to customer |
| `OrderStatusChanged` | `CreateOrderStatusHistory` | critical | Record in order_status_history |
| `PaymentSucceeded` | `HandlePaymentSuccess` | critical | Updates payment, order, inventory |
| `PaymentFailed` | `HandlePaymentFailure` | critical | Updates order, releases stock |
| `RefundProcessed` | `UpdateOrderRefundStatus` | default | Update order.payment_status |
| `LowStockThresholdReached` | `SendLowStockAlert` | default | Notify tenant admin |
| `FlashSaleStarted` | `IndexFlashSaleProducts` | default | Update cache / search index |
| `ShipmentStatusUpdated` | `NotifyCustomerShipmentUpdate` | default | Push/email to customer |
| `VendorApproved` | `SendVendorApprovalEmail` | default | Email to vendor |

---

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ReleaseExpiredReservationsJob` | Every minute | Release expired inventory reservations |
| `ExpireCartsJob` | Every 15 minutes | Mark expired carts, release reservations |
| `ActivateScheduledFlashSalesJob` | Every minute | Start flash sales at `starts_at` |
| `EndExpiredFlashSalesJob` | Every minute | End flash sales at `ends_at` |
| `RetryFailedPaymentWebhooksJob` | Every 5 minutes | Retry `payment_events` not yet processed |
| `GenerateCommerceReportSnapshotsJob` | Daily at 01:00 | Pre-compute daily/monthly report snapshots |
| `PurgeExpiredGuestCartsJob` | Daily at 02:00 | Hard-delete old guest carts |
| `ProcessPendingExportsJob` | Every 5 minutes | Process queued export requests |
| `CleanOldNotificationsJob` | Weekly | Purge read notifications older than 90 days |

Register all in `Console/Kernel.php` or via `bootstrap/app.php` scheduler.

---

## Background Jobs

| Job | Queue | Description |
|---|---|---|
| `ProcessPaymentWebhookJob` | critical | Parse and process a payment provider webhook event |
| `ProcessShippingWebhookJob` | critical | Parse and process a carrier tracking update |
| `ImportProductsJob` | imports | Bulk import products from CSV |
| `ExportOrdersJob` | exports | Generate order export file |
| `ExportProductsJob` | exports | Generate product export file |
| `SendBulkNotificationJob` | default | Send notification to a topic or user group |
| `SyncProductSearchIndexJob` | default | Update product in search index after change |
| `GenerateReportSnapshotJob` | maintenance | Generate and cache a specific report snapshot |
| `ProcessImageVariantsJob` | default | Generate thumbnails after product image upload |
| `SendOrderNotificationJob` | default | Send transactional notification for an order event |

---

## Queue Retry & Dead Letter Strategy

```php
// Job class configuration
public int $tries = 3;
public int $backoff = 60; // seconds between retries

public function failed(Throwable $exception): void
{
    // Log to error channel
    Log::channel('jobs')->error('Job failed', [
        'job' => static::class,
        'exception' => $exception->getMessage(),
    ]);
    // For payment jobs: notify platform admin
}
```

For `ProcessPaymentWebhookJob`: after 3 failures, flag `payment_events.processed = false`
and alert the platform admin. These must be resolved manually.

For import/export jobs: store job status in a `job_batches` or custom `async_jobs`
table so the UI can poll progress.
