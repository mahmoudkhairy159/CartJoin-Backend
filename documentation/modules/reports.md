# CommerceReport Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\CommerceReport`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P2 — build after Order, Payment, Inventory, Shipping are live

## Responsibility

Provides commerce analytics and reporting for tenant admins (their store data)
and platform admins (aggregate cross-tenant data). Reports read from finalized
transactional tables only — they never write to business records.

## Design Principles

- **No dedicated report tables** for raw data — query the transactional tables directly
- **`commerce_report_snapshots`** table only for pre-computed period aggregates (daily job)
- Dashboard widget endpoints return from cache (TTL 5 min per tenant)
- All reports support period filtering (`from`, `to`, `period=daily|weekly|monthly`)
- All reports support CSV/Excel export via queued jobs

## Tenant Admin Reports

| Report | Endpoint | Key Metrics |
|---|---|---|
| Revenue overview | `GET /api/tenant/reports/revenue` | GMV, net revenue, AOV, refund rate by period |
| Order analytics | `GET /api/tenant/reports/orders` | Orders by status, fulfillment rate, daily volume |
| Top products | `GET /api/tenant/reports/products/top` | Best sellers by quantity and revenue |
| Top categories | `GET /api/tenant/reports/categories/top` | Revenue and order share by category |
| User analytics | `GET /api/tenant/reports/Users` | New vs returning, LTV, acquisition trend |
| Inventory levels | `GET /api/tenant/reports/inventory` | On-hand, reserved, low-stock, out-of-stock counts |
| Coupon performance | `GET /api/tenant/reports/coupons` | Redemption count, total discount, revenue with coupon |
| Payment summary | `GET /api/tenant/reports/payments` | Paid/failed/refunded by gateway and period |
| Shipping summary | `GET /api/tenant/reports/shipping` | Shipments by status, avg delivery time, returns |
| Flash sale results | `GET /api/tenant/reports/flash-sales` | Revenue during sale vs pre-sale baseline |
| Vendor performance | `GET /api/tenant/reports/vendors` | Orders/revenue per vendor (marketplace mode only) |

## Platform Admin Reports

| Report | Endpoint | Key Metrics |
|---|---|---|
| Platform revenue | `GET /api/admin/reports/platform-revenue` | Total GMV across all tenants |
| Tenant activity | `GET /api/admin/reports/tenant-activity` | Orders/revenue per tenant, active tenants |
| User growth | `GET /api/admin/reports/user-growth` | New registrations per tenant per period |
| Payment health | `GET /api/admin/reports/payment-health` | Failed payment rates, refund rates, gateway distribution |
| Moderation queue | `GET /api/admin/reports/moderation` | Pending vendor approvals, flagged content |

## Dashboard Widget Endpoint

```
GET /api/tenant/dashboard
→ today: { orders, revenue, new_Users }
→ this_month: { orders, revenue }
→ pending_orders, low_stock_items, pending_contact_messages
Cache: 5 minutes per tenant. Invalidated on new order, stock change, new message.
```

## Export Support

```
POST /api/tenant/reports/export/{type}   → returns { job_id }
GET  /api/tenant/reports/exports/{jobId} → { status, download_url }
```
Export job runs on `exports` queue. File available for 24 hours after generation.

## Database Tables

### `commerce_report_snapshots`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable; NULL = platform-wide snapshot |
| `report_type` | varchar | — |
| `period_granularity` | varchar(20) | default `daily` (daily\|weekly\|monthly) |
| `period_start` | date | — |
| `period_end` | date | — |
| `data` | json | — |
| `generated_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, report_type, period_start)`, `INDEX(tenant_id, period_granularity)`

---

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `GenerateCommerceReportSnapshotsJob` | Daily 01:00 | Pre-compute daily/monthly aggregates into `commerce_report_snapshots` |
| `CleanOldReportSnapshotsJob` | Weekly | Delete snapshots older than 90 days |

## Dependencies

`Core`, `Tenant`, `Order`, `Inventory`, `Payment`, `Coupon`, `Shipping`, `User`, `Product`
