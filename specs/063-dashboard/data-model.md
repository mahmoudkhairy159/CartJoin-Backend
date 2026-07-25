# Data Model: Dashboard Module Implementation

## New Migration

### `dashboard_widget_snapshots`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | nullable bigint unsigned, FK → tenants, cascade | Null for platform-level (cross-tenant) snapshots |
| `vendor_id` | nullable bigint unsigned (soft ref, no FK) | Null for non-vendor widgets |
| `guard` | string | `admin-api`/`tenant-api`/`vendor-api` |
| `widget_key` | string | e.g. `low_stock_count` |
| `period` | string | e.g. `today`/`7d`/`30d` |
| `value` | json | The computed widget payload |
| `computed_at` | timestamp | When this snapshot was generated |

Indexes: `(tenant_id, vendor_id, widget_key, period)`.

Created for forward compatibility per the doc's own documented entity — not
populated by any job in this pass (all four in-scope widgets are computed
live, per Clarifications/R4). A future spec adding a scheduled-refresh job
for expensive widgets (once Order/Payment/Reports are real) will populate
this table without needing a new migration.

## New Contract (no additional schema)

### `DashboardServiceInterface`

```php
getWidget(string $guard, int $actorId, ?int $tenantId, ?int $vendorId, string $widgetKey, string $period): array
```

Returns either the live-computed widget payload (for one of the four
in-scope widgets) or `{available: false, reason: 'not_yet_implemented'}`
for any other registered-but-deferred widget key.

## Widget Registry (in-code, not a DB table)

| Widget Key | Guard(s) | Source |
|---|---|---|
| `low_stock_count` | Tenant, Vendor | `Modules\Inventory` — direct query |
| `product_catalog_count` | Tenant | `Modules\Product` — direct query |
| `pending_approval_status` | Vendor | `tenant_vendors.status` — direct query |
| `open_support_tickets_count` | Tenant | `Modules\SupportTicket` — direct query, correctly tenant-scoped per `062` |

Deferred widgets (`revenue`, `gmv`, `order_count`, `payout_status`, etc.)
are registered with `available: false` — the registry knows about them by
name (from the doc) but has no resolver behind them yet.
