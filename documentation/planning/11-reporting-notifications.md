# 11 — Reporting & Notification Strategy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Reporting Architecture

### Design Principles
1. Reports READ finalized data only — they never mutate business records.
2. Reports are tenant-scoped by default. Platform admins get aggregate views.
3. Real-time dashboard metrics use direct queries. Periodic reports (daily/monthly)
   use pre-computed snapshots stored in `commerce_report_snapshots`.
4. Heavy aggregation queries run in background jobs and cache results. Dashboard
   endpoints return from cache; cache TTL = 5 minutes for live, 1 hour for period.
5. All report endpoints support CSV/Excel export via queued export jobs.

---

## Report Types

### Tenant Admin Reports

| Report | Key Metrics | Query Source |
|---|---|---|
| **Revenue Overview** | GMV, net revenue, average order value, refund rate | `orders`, `payments`, `refunds` |
| **Order Analytics** | Orders by status, orders by day/week/month, fulfillment rate | `orders`, `order_status_history` |
| **Top Products** | Best-selling by quantity and revenue, low performers | `order_items` |
| **Top Categories** | Revenue by category | `order_items` + `product_category` |
| **Customer Analytics** | New vs returning, customer LTV, acquisition by period | `orders`, `users` |
| **Inventory Levels** | Current stock, reserved, low-stock alerts, out-of-stock | `inventory_balances` |
| **Coupon Performance** | Redemption count, total discount given, revenue with coupon | `coupon_redemptions`, `orders` |
| **Payment Summary** | Paid, pending, failed, refunded by gateway | `payments`, `payment_intents` |
| **Shipping Summary** | Shipments by status, avg delivery time, returns | `shipments`, `shipment_events` |
| **Flash Sale Results** | Revenue during sale, items sold, vs pre-sale baseline | `flash_sale_products`, `order_items` |
| **Vendor Performance** (if marketplace) | Orders per vendor, revenue per vendor | `order_items`, `products.vendor_id` |

### Platform Admin Reports

| Report | Key Metrics |
|---|---|
| **Platform Revenue** | Total GMV across tenants, commission (if applicable) |
| **Tenant Activity** | Active tenants, orders per tenant, top tenants |
| **User Growth** | New users per day, registrations by tenant |
| **Payment Health** | Failed payments, refund rates, gateway distribution |
| **Moderation Queue** | Pending vendor approvals, flagged products |

---

## Report API Structure

```
GET /api/tenant/reports/revenue?period=monthly&from=2026-01-01&to=2026-06-30
GET /api/tenant/reports/orders?period=weekly&status=delivered
GET /api/tenant/reports/products/top?limit=10&by=revenue
GET /api/tenant/reports/inventory?threshold=low_stock
GET /api/tenant/reports/coupons?coupon_id=5
GET /api/tenant/reports/export/{type}    (async — returns job_id)
GET /api/tenant/reports/exports/{jobId}  (poll status, download when ready)

GET /api/admin/reports/platform-revenue
GET /api/admin/reports/tenant-activity
```

---

## Dashboard Widgets (Quick Stats)

These are lightweight queries returning current-period summaries:

```
GET /api/tenant/dashboard
Response:
{
  "today": {
    "orders": 12,
    "revenue": 4500.00,
    "new_customers": 3
  },
  "this_month": {
    "orders": 243,
    "revenue": 87000.00
  },
  "pending_orders": 8,
  "low_stock_items": 5,
  "pending_contact_messages": 2
}
```

Cache key: `dashboard:tenant:{tenant_id}`, TTL: 5 minutes.
Invalidate on: new order, inventory update, new contact message.

---

## Notification Strategy

### Notification Channels
The existing Notification module supports: database, push (FCM), email, SMS.
All commerce notifications use this existing infrastructure.

### Transactional Notifications

| Trigger | Recipient | Channels |
|---|---|---|
| New order placed | Customer | email, database |
| New order placed | Tenant admin | database, push |
| Order confirmed (payment paid) | Customer | email, database, push |
| Order status changed | Customer | email, push |
| Order cancelled | Customer | email, push |
| Shipment dispatched | Customer | email, push, SMS |
| Shipment delivered | Customer | push |
| Refund processed | Customer | email, database |
| Low stock threshold reached | Tenant admin | database, push |
| New contact message | Tenant admin | database, push |
| Contact message replied | Customer | email |
| Flash sale starting | Subscribed customers | push |
| Vendor approved | Vendor | email |
| New vendor application | Tenant admin | database |

### Notification Template Structure

Notifications are stored in the existing notifications module with translations.
Each notification type has:
- `type` key (e.g., `order.placed`, `shipment.dispatched`)
- Channel-specific content (email HTML template, push title + body, SMS text)
- Translatable per locale

### Customer Notification Preferences

Customers control which notification types and channels they receive via the
existing `user_notification_settings` pattern. Commerce notifications should
respect opt-out flags. Transactional notifications (order confirmation, payment)
CANNOT be opted out of — they are legally required.

---

## Import/Export Strategy

### Supported Imports
| Resource | Module | Format | Notes |
|---|---|---|---|
| Products | Product | CSV, Excel | Includes variants, images, categories |
| Inventory adjustments | Inventory | CSV | Bulk stock updates |
| Customers | User | CSV | Admin-initiated bulk import |
| Orders | Order | — | NOT supported (orders must be placed through flow) |
| Coupons | Coupon | CSV | Bulk coupon code generation |

### Import Flow
```
1. Tenant admin uploads file → POST /api/tenant/{resource}/import
2. File stored to disk
3. ImportPreviewService validates headers and first 5 rows → returns preview
4. Admin confirms → dispatch ImportJob to `imports` queue
5. Job processes in batches (500 rows/batch)
6. Progress tracked in job_batches table
7. Errors collected per row, reported in completion notification
8. Admin notified on success/failure
```

### Supported Exports
| Resource | Module | Format |
|---|---|---|
| Products | Product | CSV, Excel |
| Orders | Order | CSV, Excel |
| Customers | User | CSV |
| Inventory levels | Inventory | CSV, Excel |
| Coupon redemptions | Coupon | CSV |
| Revenue report | CommerceReport | CSV, Excel |
| Order items | CommerceReport | CSV, Excel |

### Export Flow
```
1. Tenant admin requests export → POST /api/tenant/{resource}/export
2. Dispatch ExportJob to `exports` queue
3. Return job_id → admin polls GET /api/tenant/exports/{jobId}
4. Job generates file, stores to temp disk with TTL (24 hours)
5. Status: processing → ready → expired
6. On ready: admin downloads file
7. File deleted after download or TTL expiry
```

### Import/Export Conventions
- Reuse existing `ImportPreviewService` and `UploadFileTrait` from Core module
- Each exportable model implements a `{Model}Export` class using
  `maatwebsite/laravel-excel`
- Include import validation in `{Model}Import::rules()` and `::customValidationMessages()`
- All import/export operations must be tenant-scoped
