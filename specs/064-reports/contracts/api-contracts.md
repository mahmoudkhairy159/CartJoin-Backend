# API Contract: Reports Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reports/{type}` | `tenantPermission:reports.show` | `?period=daily\|weekly\|monthly` — latest snapshot or unavailable shape |
| `POST /reports/export/{type}` | `tenantPermission:reports.export` | Returns `{job_id}`, runs on `exports` queue |
| `GET /reports/exports/{jobId}` | `tenantPermission:reports.export` | `{status, download_url}` — link expires after 24h |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reports/{type}` | `vendorPermission:reports.show` | Own vendor + active tenant workspace only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reports/{type}` | `permission:reports.show` | Cross-tenant (platform-wide, `tenant_id = NULL` snapshots) or per-tenant |

## User surface — CONFIRMED UNCHANGED (empty)

No User-facing Reports capability exists per the doc (no User row in its
Actors table). `user-api.php` remains empty.

## Response shape

```json
// Available (registered generator)
{ "report_type": "inventory_levels", "period_start": "...", "period_end": "...", "data": { "on_hand": 120, "reserved": 15, "low_stock": 3, "out_of_stock": 1 } }

// Unavailable (unregistered generator — e.g. revenue, orders, payments)
{ "report_type": "revenue", "available": false, "reason": "not_yet_implemented" }
```
