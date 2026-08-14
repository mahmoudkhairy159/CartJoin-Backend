# [BUG] Queued vendor import reports success before chunks run

**Module:** Vendor
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Resolution:** `Modules/Vendor/App/Imports/VendorsImport.php` no longer implements `ShouldQueue` (it now implements only `WithChunkReading` alongside `ToCollection`/`WithBatchInserts`/`WithHeadingRow`/`WithProgressBar`), so `Excel::import()` inside `ImportVendorsJob::processImport()` runs synchronously within the already-queued `ImportVendorsJob` instead of dispatching a second, detached Laravel Excel queue chain. There is now exactly one queue orchestration layer: `ImportVendorsJob` owns completion, aggregate `getStats()`, cleanup, and retry/failure state, and all of that now genuinely reflects every chunk. Additionally, `VendorService::import()` now explicitly dispatches `ImportVendorsJob` onto the named `imports` queue (`->onQueue(config('vendor.queues.imports', 'imports'))`) rather than the default queue, closing the queue-routing gap called out in the acceptance criteria. Mirrors the same fix already applied to `Modules/Admin/App/Imports/AdminsImport.php`.

**Location(s):**
- `Modules/Vendor/App/Jobs/ImportVendorsJob.php:37-67`
- `Modules/Vendor/App/Jobs/ImportVendorsJob.php:79-92`
- `Modules/Vendor/App/Jobs/ImportVendorsJob.php:115-130`
- `Modules/Vendor/App/Imports/VendorsImport.php:7-18`

**Related code:**
- `vendor/maatwebsite/excel/src/ChunkReader.php:83-100`
- `Modules/Vendor/App/Services/VendorService.php:173-183`

**Related documentation:**
- `documentation/ai-context.md`
- `documentation/planning/10-events-jobs-queues.md`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

The outer import job calls `Excel::import()` with an import that itself implements both `ShouldQueue` and `WithChunkReading`. Laravel Excel therefore dispatches a queued import chain and returns immediately. The outer job then reads its untouched in-memory statistics, logs completion, and deletes the source file before the chunk jobs have completed.

## Evidence

- `VendorsImport` implements `ShouldQueue` and `WithChunkReading`.
- Installed Laravel Excel's `ChunkReader` returns a `PendingDispatch` containing `QueueImport` and its chunk chain for such imports.
- `processImport()` ignores that dispatch result and immediately calls `getStats()` on the original import object.
- `handle()` logs those premature stats and calls `cleanupFile()`.
- The module tests do not exercise the real queued import orchestration.

## Expected behavior

One queue orchestration layer owns the import lifecycle. Completion, aggregate statistics, cleanup, retry/failure state, and notification occur only after all chunks finish successfully or reach a terminal failure.

## Actual behavior

The API's job can be marked successful with default statistics while chunk work is still pending, later chunk failures are detached from that result, and the local source file is removed prematurely.

## Why it matters

Operators receive false success, failures can be missed, retry semantics split across two job layers, and queued chunks may lose their source file depending on when the reader needs it.

## Root cause

A queueable import was wrapped in a second queue job as though `Excel::import()` were synchronous.

## Reproduction / Failure scenario

1. Upload a multi-chunk vendor spreadsheet.
2. The outer job runs and calls `Excel::import()`.
3. Laravel Excel dispatches its queue chain and returns.
4. The outer job logs zero/default stats and deletes the file.
5. A later chunk fails or cannot read the source, but the original job already reported success.

## Suggested direction

Choose one orchestration model: either make the import synchronous inside the already queued wrapper, or dispatch Laravel Excel's queued import directly and attach after-import/failure cleanup and aggregation jobs to its chain. Route the resulting work explicitly to the `imports` queue.

## Tests required

- Completion is not recorded until every chunk completes.
- Aggregate stats contain results from all chunks.
- The source remains available for the entire import and is cleaned once at terminal completion/failure.
- A chunk failure marks the overall import failed and does not log success.
- All import jobs use the named `imports` queue.

## Affected modules

- AuditLog/Notification — future operational reporting must receive truthful terminal state.

## Dependencies / Related findings

- [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md)

## Recommendation

Disable or clearly mark vendor import as unreliable until the double-queue lifecycle is replaced.

## Acceptance criteria

- There is one authoritative import lifecycle and one terminal result.
- Stats and success/failure reflect all chunks.
- Cleanup happens after terminal completion only.
- Work is routed to `imports`, with retry and failure tests using the actual queue path.

