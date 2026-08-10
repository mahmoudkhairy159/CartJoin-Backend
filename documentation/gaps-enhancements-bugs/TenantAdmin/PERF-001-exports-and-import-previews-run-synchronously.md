# [PERF] Exports and import previews run synchronously

**Module:** TenantAdmin
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Services/TenantAdminService.php:244-263`
- `Modules/TenantAdmin/App/Services/TenantAdminService.php:301-328`

**Related code:**
- `Modules/TenantAdmin/App/Exports/TenantAdminsExport.php`
- `Modules/TenantAdmin/App/Imports/TenantAdminsImportPreview.php`
- `Modules/TenantAdmin/App/Http/Controllers/Admin/TenantAdminController.php:201-237`
- `Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantAdminController.php:231-273`

**Related documentation:**
- `documentation/architecture.md`
- `documentation/ai-context.md`
- `documentation/business-requirements/tenant-admin.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — described queued import/export but live export and preview remain synchronous

## Description

Both Admin and Tenant export endpoints call `Excel::download()` on the API worker. Import validation uploads the file and calls `Excel::import()` synchronously to scan the workbook before responding. Chunked query/import concerns reduce memory pressure but do not release the request worker.

## Evidence

- `export()` estimates count and immediately returns `Excel::download()`.
- Both controllers delegate directly to that service during the request.
- `validateImport()` performs the full preview through `Excel::import()` before returning stats.
- Import requests accept files up to the shared configured limit and the job timeout is 900 seconds, indicating potentially substantial workloads.
- Project conventions require exports/imports and other long-running work to use named queues.

## Expected behavior

Large exports and validation previews are queued, return a job/artifact ID quickly, and notify the requesting actor when an expiring result is ready.

## Actual behavior

Workbook generation and preview parsing occupy API workers until completion or timeout.

## Why it matters

Large staff datasets can exhaust PHP workers, increase tail latency for unrelated tenant requests, and make retries duplicate expensive work.

## Root cause

Only persistence import was moved to jobs; export delivery and dry-run validation retained the original synchronous Excel facade flow.

## Reproduction / Failure scenario

1. Populate a tenant with a large staff dataset or submit a maximum-size workbook.
2. Call export or `/import/validate`.
3. Observe that the HTTP request stays open while Excel generation/parsing runs.
4. Concurrent API capacity declines until the work completes.

## Suggested direction

Queue export and preview workloads on `exports`/`imports`, store short-lived artifacts/results, return 202 with a status handle, and deliver completion through notifications.

## Tests required

- Endpoints return promptly with an accepted job ID.
- Jobs use the correct queue and retain tenant/requester context.
- Artifacts/results are accessible only to the requester/tenant and expire.
- Empty, failed, and retried jobs produce stable status responses.

## Dependencies / Related findings

- [ARCH-001](ARCH-001-import-jobs-use-the-default-queue.md)

## Recommendation

Move these workloads off request workers before production-scale imports/exports.

## Acceptance criteria

- No full Excel export or preview executes in an API request.
- Export and preview endpoints return asynchronous handles.
- Queue/artifact/result ownership is tenant-safe and observable.
- Completion and failure are communicated without polling unbounded logs.

