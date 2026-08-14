# [PERF] Exports and import previews run synchronously

**Module:** Vendor
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Resolution:** Mirrored the `exports`/`imports` job-polling pattern already established in `Modules/Admin` for the same finding:
- New `vendor_export_jobs` table + `VendorExportJob` model + `VendorExportJobType`/`VendorExportJobStatus` enums track export/import-preview lifecycle (queued → processing → completed/failed/expired).
- `VendorService::export()` and `validateImport()` now create a `VendorExportJob` row and dispatch `GenerateVendorsExportJob` / `GenerateVendorsImportPreviewJob` (both `ShouldQueue`, routed to `config('vendor.queues.exports'|'imports')`) instead of calling `Excel::download()`/`Excel::import()` inline; both return a `job_id` immediately.
- New `VendorService::showExportJob()` / `downloadExportJob()`, scoped to the requesting admin (`belongsToRequester()`), back new `GET /vendors/export/{job}/status`, `GET /vendors/export/{job}/download`, and `GET /vendors/import/validate/{job}/status` routes in `Modules/Vendor/App/Http/Controllers/Admin/VendorController.php`. Dispatch responses use `202 Accepted`.
- New `PruneVendorExportJobsCommand` (scheduled hourly in `VendorServiceProvider`) deletes expired workbook artifacts and marks jobs `EXPIRED` so stale files are never served.

No full vendor export or import-preview parse now executes on an HTTP request worker. Implemented together with [BUG-002](BUG-002-queued-vendor-import-reports-success-before-chunks-run.md)'s already-corrected single-queue-orchestration import path.

**Location(s):**
- `Modules/Vendor/App/Services/VendorService.php:141-160`
- `Modules/Vendor/App/Services/VendorService.php:203-224`

**Related code:**
- `Modules/Vendor/App/Http/Controllers/Admin/VendorController.php:184-204`
- `Modules/Vendor/App/Exports/VendorsExport.php`
- `Modules/Vendor/App/Imports/VendorsImportPreview.php`

**Related documentation:**
- `documentation/ai-context.md`
- `documentation/planning/10-events-jobs-queues.md`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

Vendor export builds and streams the complete XLSX from the request by calling `Excel::download()`. Import validation uploads the spreadsheet and calls `Excel::import()` synchronously before returning preview statistics. Both are explicitly long-running workload classes that project rules assign to named queues.

## Evidence

- Export counts matching vendors, constructs `VendorsExport`, and returns `Excel::download()` from the service call.
- Preview constructs `VendorsImportPreview` and blocks on `Excel::import()`.
- These paths are invoked directly from Admin API controller actions.
- Neither path dispatches an `exports`/`imports` job or returns a polling/download token.

## Expected behavior

The API validates and enqueues work, returns an accepted job identifier, and serves the finished export/preview result asynchronously with authorization, expiry, status, and failure reporting.

## Actual behavior

API workers perform spreadsheet generation and parsing inline for the full request duration.

## Why it matters

Large datasets/files consume request or Octane workers, increase timeouts and memory pressure, and let a few admin requests reduce availability for unrelated traffic.

## Root cause

Chunk-capable Excel classes were mistaken for asynchronous request execution; chunking limits per-batch memory but does not move work off the request worker.

## Reproduction / Failure scenario

1. Populate a large vendor dataset or upload a near-limit spreadsheet.
2. Call export or validate-import.
3. Observe the HTTP request remain open while PHP generates/parses the workbook.
4. Concurrent requests contend for the same worker capacity and may time out.

## Suggested direction

Dispatch exports to `exports` and previews to `imports`; persist tenant/actor-aware job status and store generated artifacts privately with expiring authorized download URLs.

## Tests required

- API actions return promptly with a job ID rather than a completed workbook/result.
- Jobs use their required named queues.
- Status/result access is limited to the initiating authorized actor.
- Large jobs report failure, expiry, and cleanup deterministically.

## Affected modules

- Notification — can deliver terminal export/import status.

## Dependencies / Related findings

- [BUG-002](BUG-002-queued-vendor-import-reports-success-before-chunks-run.md)

## Recommendation

Adopt the shared queued import/export contract before increasing spreadsheet limits or dataset size.

## Acceptance criteria

- No full vendor export or preview executes on an HTTP worker.
- Jobs use `exports` and `imports` respectively.
- Status, authorization, expiry, cleanup, and failure behavior are covered by tests.
