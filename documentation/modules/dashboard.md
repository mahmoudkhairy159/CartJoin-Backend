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

## Rules

- Dashboard queries are tenant-scoped except platform-admin aggregate views.
- Vendor dashboard queries are dual-scoped by `vendor_id` and current `tenant_id`.
- Expensive widgets read from report snapshots or cache.
- Dashboard cache keys include actor, tenant, vendor, period, currency, and filters.

## TODOs

- [ ] Define widget registry and permissions.
- [ ] Add snapshot jobs for high-cost metrics.
- [ ] Add stale-cache indicators for admins.
