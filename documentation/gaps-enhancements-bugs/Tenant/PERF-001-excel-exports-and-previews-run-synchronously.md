# [PERF] Tenant Excel exports and import previews run synchronously on API workers

**Module:** Tenant
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Services/TenantService.php:65-84`
- `Modules/Tenant/App/Services/TenantService.php:127-147`
- `Modules/Tenant/App/Services/TenantBranchService.php:158-177`
- `Modules/Tenant/App/Services/TenantBranchService.php:227-247`

**Related code:**
- `Modules/Tenant/App/Exports/TenantsExport.php`
- `Modules/Tenant/App/Exports/TenantBranchesExport.php`
- `Modules/Tenant/App/Http/Requests/Admin/Tenant/ImportTenantsRequest.php`
- `Modules/Tenant/App/Http/Requests/Admin/TenantBranch/ImportTenantBranchesRequest.php`

**Related documentation:**
- `documentation/architecture.md`
- `documentation/business-rules.md`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — retained synchronous export behavior

## Description

Tenant and branch export requests generate and stream XLSX files inside the HTTP request. Both import-validation endpoints synchronously parse uploaded spreadsheets (accepted up to 10 MB) before returning preview statistics. These are explicitly classified as queued workloads by project convention.

## Evidence

Both export methods call `Excel::download()` directly. Both validation methods call `Excel::import()` directly; neither dispatches a job or returns an asynchronous artifact/status handle.

## Expected behavior

Exports and imports/previews execute on their named queues, store artifacts privately, and expose status plus authorized expiring downloads/results.

## Actual behavior

Four endpoints perform CPU-, memory-, DB-, and file-intensive spreadsheet work on the request/Octane worker.

## Why it matters

Large tenant/branch datasets or 10 MB spreadsheets can exhaust request timeouts/memory and monopolize long-lived workers, degrading unrelated API traffic. A dropped connection also loses the response after work was performed.

## Root cause

The original direct-download/preview implementation was preserved when queued imports were added.

## Reproduction / Failure scenario

1. Populate a large tenant/branch dataset or upload a near-limit spreadsheet.
2. Call export or import validation.
3. The API worker remains occupied until all rows and the XLSX/preview are processed.
4. Concurrent normal requests wait or move to other workers, increasing latency and memory pressure.

## Suggested direction

Dispatch export and preview jobs to `exports`/`imports`, persist progress/results privately, and return an accepted/status response with authorized retrieval.

## Tests required

- Endpoints dispatch the correct job and return without running spreadsheet processing inline.
- Jobs use the named queues and handle retries/failure cleanup.
- Export artifacts are private and downloadable only by the requesting authorized actor.
- Large-file preview reports progress/failure without blocking a request.

## Dependencies / Related findings

- [ARCH-002](ARCH-002-import-jobs-use-default-queue.md)

## Recommendation

Fix before production — the current behavior can exhaust Octane workers under normal bulk administration workloads.

## Acceptance criteria

- No request path invokes `Excel::download()` or `Excel::import()` for bulk work.
- Export jobs run on `exports`; import/preview jobs run on `imports`.
- Status, authorization, cleanup, retry, and private-download behavior are tested.

## Resolution

Mirrored the Admin module's PERF-001 fix (`documentation/gaps-enhancements-bugs/Admin/PERF-001-exports-and-import-previews-run-synchronously.md`) onto Tenant and TenantBranch:

- Added `tenant_export_jobs` and `tenant_branch_export_jobs` tables (`Modules/Tenant/Database/migrations/2026_08_14_120000_create_tenant_export_jobs_table.php`, `..._120100_create_tenant_branch_export_jobs_table.php`) backing new `TenantExportJob`/`TenantBranchExportJob` models with `TenantExportJobStatus`/`TenantExportJobType` and `TenantBranchExportJobStatus`/`TenantBranchExportJobType` tinyInteger-backed enums (QUEUED/PROCESSING/COMPLETED/FAILED/EXPIRED; EXPORT/IMPORT_PREVIEW).
- `TenantService::export()` and `TenantBranchService::export()` now create a job row and dispatch `GenerateTenantsExportJob`/`GenerateTenantBranchesExportJob` on the `tenant.queues.exports` queue instead of calling `Excel::download()` inline; both return a job-dispatch payload (job id, status, estimated row count).
- `TenantService::validateImport()` and `TenantBranchService::validateImport()` now create a job row and dispatch `GenerateTenantsImportPreviewJob`/`GenerateTenantBranchesImportPreviewJob` on the `tenant.queues.imports` queue instead of calling `Excel::import()` inline, and gained an optional `?int $requesterId` parameter for ownership scoping.
- Added `TenantServiceInterface`/`TenantBranchServiceInterface::showExportJob()` and `downloadExportJob()` for status polling and authorized, expiring downloads (jobs are scoped to the requesting admin; a foreign/expired/missing job returns a 404-shaped error, never a leak).
- `Admin/TenantController` and `Admin/TenantBranchController` gained `exportTenantsStatus`/`downloadExportedTenants`/`importPreviewStatus` (Tenant) and `exportStatus`/`downloadExported`/`importPreviewStatus` (TenantBranch) actions, a private `authId()` helper, and a `handleExportJobResult()` helper returning 202 Accepted on dispatch (`BaseController` has no shared equivalent, so it was duplicated locally per the Admin pattern). New routes: `GET /export/{job}/status`, `GET /export/{job}/download`, `GET /import/validate/{job}/status` under both the `tenants.` and `tenant-branches.` route groups in `Modules/Tenant/routes/admin-api.php`.
- Added `PruneTenantExportJobsCommand` (`tenants:prune-export-jobs`) and `PruneTenantBranchExportJobsCommand` (`tenant-branches:prune-export-jobs`), both scheduled hourly from `TenantServiceProvider::registerCommandSchedules()` (previously a no-op stub).
- `Modules/Tenant/config/config.php` gained shared `queues.exports`/`queues.imports`, `export_job_expiry_hours` (24), and `export_disk` (local) keys serving both Tenant and TenantBranch.
- `Modules/Tenant/App/Jobs/ImportTenantsJob.php`/`ImportTenantBranchesJob.php` (the real bulk-import path, already queued on `imports`) were left untouched.

