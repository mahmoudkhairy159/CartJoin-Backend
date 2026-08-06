# Reports Module

> **Status:** Implemented — P2 snapshot-backed reporting (revised 2026-08-06)

**Namespace:** `Modules\Reports`  
**Guards:** `admin-api`, `tenant-api`, `vendor-api`  
**Routes:** `api/admin/v1`, `api/tenant/v1`, `api/vendor/v1`

## Responsibility

Reports reads finalized transactional data during scheduled generation and
serves exact-period snapshots. It never mutates orders, payments, inventory,
coupons, products, users, or shipments and never runs a heavy aggregate during
a report read.

## Registered report types

`revenue`, `orders`, `inventory`, `coupons`, `payments`, `shipping`,
`products`, and `users` are backed by the current live source tables.

`top-categories`, flash-sale comparison, cross-tenant vendor consolidation, and
moderation queue remain explicitly unavailable until their source attribution
is reliable. The API returns `available: false` and
`reason: not_yet_available`; it does not fabricate zero data.

## API

```text
GET  /api/{admin|tenant|vendor}/v1/reports/{type}
POST /api/{admin|tenant|vendor}/v1/reports/{type}/export
GET  /api/{admin|tenant|vendor}/v1/reports/exports/{jobId}
```

Tenant scope comes from the authenticated tenant admin. Vendor scope requires
the authenticated vendor, `X-Tenant-ID`, and an approved `tenant_vendors`
relationship; wrong scope returns 404. Admin snapshots use nullable
`tenant_id` for cross-tenant aggregation.

## Storage and jobs

The existing `commerce_report_snapshots` table stores the report key, exact
period, JSON payload, and generation time. Replacement is logical and
transactional because the legacy table has no unique constraint.

- `GenerateReportsSnapshotsJob`: daily at 01:00; failures are isolated per
  tenant and report type.
- `CleanOldReportSnapshotsJob`: weekly; removes snapshots older than 90 days.
- `ExportReportJob`: uses the `exports` queue and makes a private result
  available for 24 hours.

See [specs/064-reports/spec.md](../../specs/064-reports/spec.md) for the
complete requirements and implementation boundary.
