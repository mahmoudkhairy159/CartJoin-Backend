# Dashboard Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Dashboard`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - operational visibility

## Responsibility

Provides role-specific dashboard widgets and KPIs for platform admins, tenants, and vendor admins. It reads from transactional modules and cached report snapshots; it does not mutate business records.

## Widget Groups

| Actor | Widgets |
|---|---|
| Platform Admin | tenant growth, GMV, vendor health, payment failures, queue health, abuse signals |
| Tenant Admin | revenue, orders, conversion, low stock, top products, support workload, vendor pending actions |
| Vendor Admin | sales by tenant, open orders, rejected products, inventory alerts, payout status |

## Key Entities

| Model | Table | Purpose |
|---|---|---|
| `DashboardWidgetSnapshot` | `dashboard_widget_snapshots` | Pre-computed value for one widget/actor/tenant/period, refreshed by scheduled jobs |
| `DashboardLayout` (optional, P3) | `dashboard_layouts` | Per-actor widget order/visibility customization |

Dashboard itself owns no transactional data — every widget query reads
from `Order`, `Payment`, `Inventory`, `Product`, `Vendor`, `SupportTicket`,
and `CommerceReport` snapshot tables via read-only query builders.

## Key Workflows

1. **Widget request** — controller resolves actor + tenant (+ vendor) from
   the guard, looks up `dashboard:{guard}:{actor_id}:{tenant_id}:{widget}:{period}`
   in cache; on miss, runs the widget's query builder and caches the result
   (default TTL 5 minutes).
2. **Snapshot refresh** — `GenerateDashboardSnapshotsJob` runs daily
   (heavy aggregates) and invalidates relevant cache keys on domain events
   (`OrderPlaced`, `PaymentCaptured`, `InventoryAdjusted`, `ReviewSubmitted`).
3. **Cross-tenant aggregate (platform admin only)** — a dedicated
   `PlatformDashboardService` bypasses per-tenant scoping but still respects
   `permission:dashboard.platform-view`.

## API Endpoints (planned)

```
GET /api/admin/v1/dashboard/widgets/{key}    permission:dashboard.show
GET /api/tenant/v1/dashboard/widgets/{key}   tenantPermission:dashboard.show
GET /api/vendor/v1/dashboard/widgets/{key}   vendorPermission:dashboard.show
```

## Rules

- Dashboard queries are tenant-scoped except platform-admin aggregate views.
- Vendor dashboard queries are dual-scoped by `vendor_id` and current `tenant_id`.
- Expensive widgets read from report snapshots or cache, never raw
  unindexed aggregate queries on request.
- Dashboard cache keys include actor, tenant, vendor, period, currency, and filters.
- A widget that has no data for the actor/tenant returns an explicit empty
  state, never a silently-omitted key (frontend contracts must be stable).

## Dependencies

`Order`, `Payment`, `Inventory`, `Product`, `Vendor`, `SupportTicket`,
`CommerceReport` (reads only), `Core` (cache helpers).

## TODOs

- [ ] Define widget registry and permissions.
- [ ] Add snapshot jobs for high-cost metrics.
- [ ] Add stale-cache indicators for admins.
- [ ] Decide whether widget layout customization (P3) is in scope for v1.
