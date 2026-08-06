# Dashboard Module — Implementation

> **Status**: Clarified
> **Spec Type**: IMPLEMENT
> **Feature ID**: 063
> **Module**: `Modules/Dashboard/`
> **Revalidated**: 2026-08-06 against the live repository

## Overview

Dashboard provides cached, read-only operational KPIs for platform, tenant, and vendor administrators. The existing module is a Laravel scaffold with an invalid customer CRUD surface and no API business logic. Unlike the original July plan, Order, Payment, Refund, Inventory, Product, Vendor, and SupportTicket are now implemented and may supply real metrics.

## Actors and Scope

| Actor | Guard | Scope |
|---|---|---|
| Platform Admin | `admin-api` | Platform-wide health and totals |
| Tenant Admin | `tenant-api` | Authenticated tenant only |
| Vendor Admin | `vendor-api` | Authenticated vendor plus approved active tenant workspace |

Customers have no Dashboard API surface.

## User Scenarios

### US1 — Tenant operating summary (P1)

A tenant admin retrieves revenue, order, catalog, stock, and support metrics for `today`, `7d`, or `30d` without accessing another tenant's data.

**Acceptance**: paid revenue and order counts reconcile with live Order/Payment records for the requested period; inventory, product, and support counts are scoped to the same tenant.

### US2 — Vendor workspace summary (P1)

A vendor admin retrieves sales, open orders, product-review backlog, and low-stock metrics for the selected approved tenant workspace.

**Acceptance**: every query is constrained by both vendor and tenant; missing, pending, suspended, or rejected workspace links return 404.

### US3 — Platform health summary (P2)

A platform admin retrieves platform totals, failed-payment count, pending vendor approvals, and open support workload.

**Acceptance**: the endpoint requires the platform Dashboard permission and never accepts tenant scope from request input.

### US4 — Stable cached contract (P1)

Dashboard clients receive a stable widget payload with cache metadata. Repeated requests for the same actor, scope, widget, and period within five minutes reuse cached data.

## Functional Requirements

- **REQ-063-001**: Expose `GET /api/{admin|tenant|vendor}/v1/dashboard/widgets/{key}` for the supported guard-specific widgets only.
- **REQ-063-002**: Supported tenant widgets are `overview`, `revenue`, `orders`, `low_stock`, `products`, and `support`.
- **REQ-063-003**: Supported vendor widgets are `overview`, `sales`, `open_orders`, `low_stock`, and `product_review`.
- **REQ-063-004**: Supported platform widgets are `overview`, `payment_health`, `vendor_approvals`, and `support`.
- **REQ-063-005**: Period is restricted to `today`, `7d`, or `30d`, defaults to `today`, and controls time-based Order/Payment metrics.
- **REQ-063-006**: Unknown or guard-incompatible widget keys return 404; a valid metric with no rows returns a real zero-valued payload.
- **REQ-063-007**: Tenant scope comes only from the authenticated tenant context. Vendor scope comes only from authenticated `vendor_id` and middleware-validated `X-Tenant-ID`.
- **REQ-063-008**: Vendor metrics verify an approved `tenant_vendors` relationship; invalid scope returns 404, not 403.
- **REQ-063-009**: Results are cached for 300 seconds using a key containing guard, actor, tenant, vendor, widget, period, and currency discriminator.
- **REQ-063-010**: Responses use `ApiResponseTrait` and include `key`, `period`, `available`, `data`, `generated_at`, and `cache_ttl_seconds`.
- **REQ-063-011**: Controllers call only `DashboardServiceInterface`; aggregate queries and manual tenant scoping are centralized in `DashboardRepository`, which extends the project base repository.
- **REQ-063-012**: All routes require their JWT guard and `dashboard.show` permission catalog entry for that surface.
- **REQ-063-013**: Dashboard owns an optional snapshot table for future expensive aggregates, but the initial live widgets do not depend on scheduled snapshots.
- **REQ-063-014**: The scaffold customer resource routes and CRUD behavior are removed; no customer endpoint is registered.

## Key Entity

`DashboardWidgetSnapshot` stores a cached/precomputed JSON payload for one guard, actor, tenant/vendor scope, widget, period, and currency. It is forward-compatible infrastructure; live request caching remains the initial serving path.

## Success Criteria

- Cross-tenant and cross-vendor fixtures never affect a scoped result.
- All monetary totals reconcile exactly to decimal source values and are returned as decimal strings, never floats.
- A warm-cache request performs no aggregate query.
- All three endpoints enforce authentication and their surface-specific permission.
- A Dashboard response remains structurally stable across empty and populated datasets.

## Edge Cases

- Empty source data produces zero counts and `"0.00"` money values.
- A vendor linked to multiple tenants sees only the selected workspace.
- An order containing products from multiple vendors contributes only the requesting vendor's line totals and counts once in that vendor's open-order count.
- Refund and partial-refund statuses are not counted as paid revenue; platform payment health reports them separately from failures.

## Out of Scope

- Customer dashboards, configurable layouts, cross-workspace vendor totals, conversion rate, queue-driver internals, projections, scheduled snapshot generation, frontend views, and Reports-module exports.

## Clarifications

### Session 2026-08-06

- Live Order and Payment implementations supersede the July assumption that commerce metrics were unavailable; real revenue/order widgets are now required.
- MVP uses repository-owned indexed aggregates plus five-minute cache. The snapshot schema is retained for future high-cost widgets, but no speculative scheduler is added.
- Vendor sales are derived from order lines joined to the owning Product because `order_items` intentionally does not persist `vendor_id`.
- Unknown or guard-incompatible widgets return 404; only valid widgets with no matching records return zero.

## Dependencies

Requires live schemas from Order, Payment, Inventory, Product, Vendor, and SupportTicket. Dashboard does not import their Eloquent models or mutate their records.
