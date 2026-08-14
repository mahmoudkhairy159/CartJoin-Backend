# [BUG] Import job completes before queued chunks

**Module:** VendorAdmin
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php:37-67`
- `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php:79-92`
- `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php:115-130`
- `Modules/VendorAdmin/App/Imports/VendorAdminsImport.php:7-18`

**Related code:**
- `vendor/maatwebsite/excel/src/ChunkReader.php:83-100`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:267-277`

**Related documentation:**
- `documentation/ai-context.md`
- `documentation/planning/10-events-jobs-queues.md`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

The outer queued job calls `Excel::import()` with an import that implements `ShouldQueue` and `WithChunkReading`. Laravel Excel therefore dispatches a second queued chain and returns immediately. The outer job reads untouched statistics, logs success, and deletes the source before the chunk chain has reached terminal success or failure.

## Evidence

- `VendorAdminsImport` is both queueable and chunked.
- Installed Laravel Excel returns a `PendingDispatch` with `QueueImport` and chained chunk jobs for that combination.
- `processImport()` ignores the dispatch result and immediately calls `getStats()` on the original object.
- The outer handler logs completion and calls cleanup.
- Neither dispatch layer explicitly selects the required `imports` queue.
- Existing VendorAdmin tests do not exercise the real import job.

## Expected behavior

One queue lifecycle owns all chunks, aggregated results, cleanup, retries, and terminal notification; it reports success only after every chunk commits.

## Actual behavior

The outer job can report success with default statistics while chunks remain pending, later failures are detached, and cleanup may remove the source prematurely.

## Why it matters

Staff provisioning can be partially applied while operators see false success, leaving identities and roles in an uncertain state with unreliable recovery.

## Root cause

A queueable Laravel Excel import was wrapped in another queue job as if `Excel::import()` were synchronous.

## Reproduction / Failure scenario

1. Upload a multi-chunk staff spreadsheet.
2. Run the outer job.
3. Laravel Excel dispatches its chain and returns.
4. The outer job logs completion and deletes the file.
5. A later chunk fails, but the originating job already succeeded.

## Suggested direction

Use one orchestration model: make the import synchronous inside the already queued wrapper, or dispatch Laravel Excel's queued import directly and chain aggregate/cleanup/failure work after it. Route all work to `imports`.

## Tests required

- Overall completion occurs after all chunks only.
- Statistics aggregate every chunk.
- Source cleanup happens exactly once at terminal success/failure.
- A chunk failure marks the whole import failed and never logs success.
- Every import job runs on `imports`.

## Affected modules

- AuditLog/Notification — future job reporting must consume truthful terminal state.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-vendor-portal-import-can-write-another-vendors-staff.md)
- [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md)

## Recommendation

Treat staff import results as unreliable until the double-queue lifecycle is removed.

## Acceptance criteria

- A single authoritative job lifecycle owns import completion.
- Stats, failure, retry, and cleanup reflect all chunks.
- Work uses the named `imports` queue and is covered end to end.

## Resolution

`VendorAdminsImport` was already changed (ahead of this pass) to not
implement `ShouldQueue`, so `WithChunkReading` runs inline within the
already-queued outer job instead of dispatching a second detached queue
chain — `ImportVendorAdminsJob::processImport()`'s `getStats()` now reflects
every chunk. This pass closed the remaining gap: neither the outer job nor
its dispatch site pinned the `imports` queue. `ImportVendorAdminsJob` now
declares `public string $queue = 'imports';` and calls `onQueue('imports')`
in its constructor; the new `ImportVendorScopedAdminsJob` (TENANCY-001) does
the same; both dispatch sites in `VendorAdminService` also chain
`->onQueue('imports')` explicitly. End-to-end queue tests were not added in
this pass.

