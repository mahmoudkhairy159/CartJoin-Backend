# API Contract: ImportExport Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /import-export/{module}/preview` | `tenantPermission:import_export.{module}` | Dry-run, returns row errors, no writes |
| `POST /import-export/{module}/import` | `tenantPermission:import_export.{module}` | Creates a queued `ImportJob`, returns `{job_id}` |
| `GET /import-export/imports/{jobId}` | `tenantPermission:import_export.{module}` | Poll progress |
| `GET /import-export/imports/{jobId}/errors` | `tenantPermission:import_export.{module}` | Downloadable error file |
| `POST /import-export/{module}/export` | `tenantPermission:import_export.{module}` | Creates a queued `ExportJob`, returns `{job_id}` |
| `GET /import-export/exports/{jobId}` | `tenantPermission:import_export.{module}` | `{status, download_url}` |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /import-export/{module}/preview` | `vendorPermission:import_export.{module}` | Own-catalog types only |
| `POST /import-export/{module}/import` | `vendorPermission:import_export.{module}` | Force-scoped to own vendor + active tenant |
| `POST /import-export/{module}/export` | `vendorPermission:import_export.{module}` | Own vendor's rows only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /import-export/{module}/import` | `permission:import_export.{module}` | Any registered type, cross-tenant |
| `POST /import-export/{module}/export` | `permission:import_export.{module}` | Any registered type, cross-tenant |

## User surface — REMOVED

No User-facing ImportExport capability exists per the doc's own "Guards"
header. The existing stray `User/ImportExportController` stub and its
route are removed, not built out.

## Response shape

`ImportJobResource` exposes `status`/`total_rows`/`processed_rows`/
`error_count`. `ExportJobResource` exposes `status`/`download_url`
(signed, time-limited)/`expires_at`.
