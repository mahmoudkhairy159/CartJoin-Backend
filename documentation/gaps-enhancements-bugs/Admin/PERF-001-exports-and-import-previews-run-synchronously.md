# [PERF] Exports and import previews run synchronously

**Module:** Admin
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Services/AdminService.php:55-80`
- `Modules/Admin/App/Services/AdminService.php:116-145`
- `Modules/Admin/App/Http/Controllers/AdminController.php:195-220`

**Related code:**
- `Modules/Admin/App/Exports/AdminsExport.php`
- `Modules/Admin/App/Imports/AdminsImportPreview.php`

**Related documentation:**
- `.specify/memory/constitution.md:123-128`
- `documentation/architecture.md:257-268`
- `documentation/architecture.md:313-323`
- `documentation/modules/admin.md:248-253`

**Related specs:**
- `specs/025-admin-audit/spec.md` — preserved direct export/preview behavior

## Description

Admin export counts and generates the XLSX inside the HTTP request through `Excel::download()`. Import validation uploads, parses, summarizes, and deletes the complete workbook before returning. Query/chunk processing limits memory but does not move CPU, database, disk, or response duration off the API worker.

## Evidence

- `export()` constructs `AdminsExport` and directly returns `Excel::download()`.
- `validateImport()` calls `Excel::import()` with the non-queued preview object and waits for stats.
- The controller returns both service results directly.
- The constitution requires imports/exports to use queued jobs, and architecture reserves `exports` and `imports` workers.

## Expected behavior

Potentially long workbook work returns an accepted job identifier promptly, executes on its named queue, and exposes authorized progress/result retrieval with expiry and cleanup.

## Actual behavior

The API worker remains occupied until export generation or full preview parsing completes, with success controlled by request/proxy timeouts.

## Why it matters

Large platform-admin datasets or repeated maximum-size previews can exhaust API workers, increase cross-platform latency, and fail after doing substantial non-durable work.

## Root cause

Chunking was treated as sufficient long-work handling while endpoint contracts remained synchronous downloads/summaries.

## Reproduction / Failure scenario

1. Populate many Admin records or upload the maximum-size workbook.
2. Call export or validation concurrently.
3. Each request holds an API worker for the complete Excel operation.
4. Requests time out or reduce capacity for unrelated platform operations.

## Suggested direction

Queue export generation on `exports` and preview parsing on `imports`; persist actor-scoped job status, authorize polling/download, expire artifacts, and limit concurrent jobs.

## Tests required

- Endpoints return promptly with job IDs and do not execute Excel work inline.
- Jobs use the correct named queue and preserve initiating actor/audit context.
- Status/download access is authorized; expiry, retry, failure, and cleanup are covered.
- Load-oriented tests show bounded HTTP latency.

## Affected modules

- BaseModule queue/result conventions and platform worker capacity.

## Dependencies / Related findings

- [BUG-001](BUG-001-import-job-finishes-before-queued-chunks.md)

## Recommendation

Schedule for next release — move unbounded workbook work off production API workers.

## Acceptance criteria

- No export or preview generates/parses a workbook inside an HTTP request.
- Work runs on the designated queue with durable observable status.
- Results are actor-authorized, expiring, retry-safe, and cleanly recoverable.
