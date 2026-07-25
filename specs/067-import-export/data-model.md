# Data Model: ImportExport Module Implementation

No new migrations. `import_jobs`, `import_row_errors`, `export_jobs`
(already migrated in `Modules/Core`) are sufficient.

## Entities (existing schema in Core, new Models + enum casts in ImportExport)

### ImportJob (maps to `import_jobs` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `ImportJobStatus` backed enum cast** | queued/previewing/processing/completed/failed/cancelled |
| `module` | string | The target module's registered key (e.g. `product`, `inventory`) |
| `total_rows`/`processed_rows`/`error_count` | unsigned int | Updated incrementally during chunked execution |

### ImportRowError (maps to `import_row_errors` table)

Append-only per-row failure records, linked via `import_job_id`.

### ExportJob (maps to `export_jobs` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `ExportJobStatus` backed enum cast** | queued/processing/completed/failed/expired |

## New Backed Enums

- **`ImportJobStatus`**, **`ExportJobStatus`** — with the standard helper set.

## New Contracts (no schema)

- **`ImportExportServiceInterface`**:
  - `preview(string $module, UploadedFile $file, int $tenantId, ?int $vendorId): array` — calls the target module's `validateImport()`, no writes (REQ-067-001).
  - `execute(int $importJobId): void` — queued, chunked, calls the target module's `import()` per chunk, force-scoping every row (REQ-067-002/003).
  - `exportModule(string $module, array $filters, int $tenantId, ?int $vendorId): ExportJob` — queues on the `exports` queue, escapes formula-injection risk (REQ-067-005).

## Module Registry (in-code, not a DB table)

A registry maps a `module` key (e.g. `product`, `inventory`, `user`) to the
concrete `BaseServiceInterface` implementation it should call. Only
modules that already override `import()`/`export()`/`validateImport()`
(rather than inheriting the default `BadMethodCallException`) are
registered as usable targets.

## State / Lifecycle

`ImportJob.status`: `queued` → `previewing` (dry-run in progress) →
`processing` (chunked execution) → `completed`/`failed`; `cancelled` is a
terminal branch from `queued`/`processing`. `ExportJob.status`: `queued` →
`processing` → `completed`/`failed`; `expired` is a terminal branch once
the signed download URL's TTL passes.
