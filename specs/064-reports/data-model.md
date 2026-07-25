# Data Model: Reports Module Implementation

No new migrations. `commerce_report_snapshots` (already migrated) is
sufficient.

## Entities (existing schema, no changes)

### CommerceReportSnapshot (`commerce_report_snapshots` table)

| Field | Notes |
|---|---|
| `tenant_id` | Nullable — `NULL` reserved for platform-wide snapshots only; every Tenant/Vendor-guard read requires a real, resolved value |
| `report_type` | String key matching a registered `ReportGeneratorInterface`, or an as-yet-unregistered name |
| `period_granularity` | `daily`\|`weekly`\|`monthly` |
| `data` | JSON — generator-specific payload shape |

## New Contracts (no schema)

- **`ReportGeneratorInterface`**: `generate(?int $tenantId, string $periodStart, string $periodEnd): array` — returns the `data` payload for one `(tenant, period)`.
- **`ReportServiceInterface`**:
  - `generateSnapshot(string $reportType, ?int $tenantId, string $periodGranularity, string $periodStart, string $periodEnd): CommerceReportSnapshot` — resolves the registered generator, writes the row; throws a specific exception for an unregistered type (REQ-064-001).
  - `getLatestSnapshot(string $reportType, ?int $tenantId, string $periodGranularity): ?CommerceReportSnapshot` — read path; returns `null` (mapped to the "unavailable" response shape) if no snapshot exists or the type is unregistered.
  - `export(string $reportType, ?int $tenantId, array $filters): array` — queues an export job, returns `{job_id}`.

## Registered Generators (in-code, not a DB table)

| Report Type Key | Generator | Source |
|---|---|---|
| `inventory_levels` | `InventoryLevelsReportGenerator` | `Modules\Inventory` — direct query |
| `coupon_performance` | `CouponPerformanceReportGenerator` | `Modules\Coupon` — direct query |

The remaining 15 documented report-type keys (`revenue`, `orders`,
`products_top`, `categories_top`, `users`, `payments`, `shipping`,
`flash_sales`, `vendors`, `platform_revenue`, `tenant_activity`,
`user_growth`, `payment_health`, `moderation`) are known names with no
registered generator — `getLatestSnapshot()` for any of them always
returns `null`, mapped to the same explicit unavailable response shape
Dashboard (063) established.

## State / Lifecycle

`CommerceReportSnapshot` rows are write-once per `(tenant_id, report_type,
period_start, period_end)` — the nightly job creates a new row per period
rather than updating a prior one, preserving history for trend analysis
and matching the doc's own "versioned snapshot schema" risk-mitigation
note.
