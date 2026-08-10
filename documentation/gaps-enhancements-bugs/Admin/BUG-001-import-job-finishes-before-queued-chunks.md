# [BUG] Import job finishes before queued chunks

**Module:** Admin
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Jobs/ImportAdminsJob.php:37-68`
- `Modules/Admin/App/Jobs/ImportAdminsJob.php:80-120`
- `Modules/Admin/App/Imports/AdminsImport.php:7-24`

**Related code:**
- `Modules/Admin/App/Services/AdminService.php:83-106`
- `vendor/maatwebsite/excel/src/Excel.php:152-161`
- `vendor/maatwebsite/excel/src/ChunkReader.php:95-100`

**Related documentation:**
- `.specify/memory/constitution.md:123-128`
- `documentation/architecture.md:257-268`
- `documentation/modules/admin.md:248-253`

**Related specs:**
- `specs/025-admin-audit/spec.md` — repaired only the outer job's queue assignment

## Description

`AdminService` correctly dispatches `ImportAdminsJob` to `imports`, but that job calls `Excel::import()` with an import object that itself implements `ShouldQueue` and `WithChunkReading`. Laravel Excel therefore returns a pending queued chunk chain instead of processing rows inline. The outer job immediately reads the still-default stats, logs success, and cleans up while the detached nested queue has not completed. The nested import declares no queue, so its queue-import/chunk chain is not pinned to `imports`.

## Evidence

- The outer job calls `processImport()`, then success logging and cleanup synchronously.
- `processImport()` constructs `AdminsImport`, calls `Excel::import()`, and immediately returns `getStats()`.
- `AdminsImport` implements `ShouldQueue` plus chunk reading.
- The installed package returns a `PendingDispatch`/`QueueImport` chain for such imports; it does not execute chunks before returning.
- The import object has no queue property or `onQueue()` selection for the nested chain.

## Expected behavior

There is one observable import orchestration boundary. Completion, final counts, cleanup, retry/failure state, and the `imports` queue all refer to the actual chunk chain and occur only after its terminal job.

## Actual behavior

The API's job ID tracks an outer wrapper that can report successful zero/default stats before any row executes, while real work continues in an independently queued chain with different queue/cleanup semantics.

## Why it matters

Operators receive false completion signals, failures occur outside the tracked job, named-queue isolation is lost, and cleanup/retry behavior can diverge from the work it is supposed to govern. This breaks a major administrator-provisioning workflow.

## Root cause

Two asynchronous models were stacked: a custom queued wrapper around a Laravel Excel import that is already self-queuing.

## Reproduction / Failure scenario

1. Dispatch an Admin import under an asynchronous queue driver.
2. Run only the `imports` worker for the outer job.
3. Observe the outer success log and default/empty stats immediately after `Excel::import()`.
4. Observe a separate Laravel Excel chain queued afterward, without the outer job's completion identity and queue guarantee.

## Suggested direction

Choose one orchestration model. Prefer the package's queued chunk chain configured onto `imports`, attach a terminal job for durable aggregate status and cleanup, and expose that chain's real identifier/progress. Alternatively, make the inner import explicitly synchronous inside the single outer job if bounded behavior is proven.

## Tests required

- Completion is not recorded until every chunk finishes.
- Final counts aggregate all chunks and failures.
- Every import/chunk/terminal job uses `imports`.
- Cleanup occurs after success or terminal failure, with retries and idempotency covered.

## Affected modules

- Shared import status/observability infrastructure.

## Dependencies / Related findings

- [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md)

## Recommendation

Fix before production — the current job contract reports completion for work that has not run.

## Acceptance criteria

- Exactly one queue orchestration owns the import lifecycle.
- Job status, stats, failure, queue name, and cleanup describe the actual chunks.
- A worker/process restart cannot leave an apparently successful but incomplete import.

## Resolution (2026-08-10)

Resolved via the "inline chunks" approach (option 1 in the bug doc's suggested
direction, mirroring the existing `Modules/User/App/Imports/UsersImport` pattern):
removed `ShouldQueue` from the five inner import classes so `Excel::import()` runs
the chunk chain inline within the single outer `*Import*Job` already pinned to
`imports`. The outer job's existing `processImport()` → `getStats()` → log/cleanup
flow is now bound to the real chunk lifecycle — `getStats()` reflects actual rows,
success is logged after the chain completes, and cleanup runs at the true terminal
point. No detached nested chain is created.

Files changed:
- `Modules/Admin/App/Imports/AdminsImport.php`
- `Modules/Tenant/App/Imports/TenantsImport.php`
- `Modules/Tenant/App/Imports/TenantBranchesImport.php`
- `Modules/Vendor/App/Imports/VendorsImport.php`
- `Modules/VendorAdmin/App/Imports/VendorAdminsImport.php`

Regression test added: `AdminImportTest::test_import_job_runs_chunks_inline_and_aggregates_real_rows`
(builds a real `.xlsx`, runs `ImportAdminsJob::handle()` synchronously, asserts the
valid rows land in the DB and the invalid row is rejected — impossible under the
old detached-chain behavior).

Durable observable status (`Core/Models/ImportJob` + status endpoint) is explicitly
out of scope here and tracked under PERF-001.
