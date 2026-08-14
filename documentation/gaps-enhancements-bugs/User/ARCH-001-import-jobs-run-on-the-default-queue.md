# [ARCH] Import jobs run on the default queue

**Module:** User
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Services/UserService.php:195-229`
- `Modules/User/App/Jobs/ImportUsersJob.php:18-31`
- `Modules/User/App/Jobs/ImportUsersJob.php:43-64`
- `Modules/User/App/Jobs/ImportTenantUsersJob.php:19-34`

**Related code:**
- `Modules/User/App/Jobs/ImportTenantUsersJob.php:36-68`

**Related documentation:**
- `documentation/architecture.md:257-268`
- `documentation/architecture.md:313-323`
- `documentation/ai-context.md:162-178`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

User import dispatches both the platform fan-out job and each tenant processing job without selecting a queue. Both use Laravel's `Queueable` trait but never set `onQueue('imports')`, so they fall onto the connection's default queue instead of the architecture's dedicated bulk-import lane.

## Evidence

- `UserService::import()` calls static `dispatch()` with no queue routing.
- `ImportUsersJob` dispatches every child tenant job with no queue routing.
- Neither job constructor nor class property selects `imports`.
- Architecture assigns CSV/Excel bulk imports to the `imports` queue; `default` is for normal notification/email work.

## Expected behavior

All user-import orchestration and processing work is explicitly routed to `imports`, with worker priority, retry, timeout, and monitoring appropriate for bulk operations.

## Actual behavior

Fan-out, file copies, workbook parsing, validation, hashing, and database writes compete on `default` with normal application jobs.

## Why it matters

Large imports can delay notifications and order emails, while scaling or pausing the dedicated import workers has no effect on this workload. Queue dashboards also misclassify operational load.

## Root cause

The jobs were made asynchronous without completing the project's queue-routing contract.

## Reproduction / Failure scenario

1. Dispatch a platform user import with many active tenants.
2. Inspect queued payload metadata for the parent and child jobs.
3. All resolve to the default queue.
4. Run only `imports` workers; no User import work is consumed.

## Suggested direction

Assign both job layers to `imports` explicitly and keep routing stable through dispatch chains/retries. Add queue-level metrics, backpressure, and idempotent retry behavior for partial fan-out.

## Tests required

- Parent and tenant child jobs are asserted onto `imports`.
- Retries preserve the queue name and tenant context.
- Platform fan-out cannot leak child work to `default`.
- Queue-specific worker configuration can process imports end to end.

## Dependencies / Related findings

- [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md)

## Recommendation

Schedule for next release — isolate bulk work before production imports contend with normal jobs.

## Acceptance criteria

- Every User import job payload names `imports`.
- Parent/child dispatch and retries preserve queue routing.
- Operational dashboards and worker configuration observe imports in the dedicated lane.
- Queue-routing tests cover both Admin fan-out and Tenant direct import.

## Review status update

Fixed on 2026-08-14. Both `ImportUsersJob` and `ImportTenantUsersJob` (`Modules/User/App/Jobs/`) now call `$this->onQueue('imports')` in their constructors, so the queue name travels with the job regardless of dispatch site. `ImportUsersJob::handle()`'s per-tenant fan-out dispatch of `ImportTenantUsersJob` chains `->onQueue('imports')` explicitly as defense-in-depth, and `UserService::import()`'s direct dispatch calls (both the Admin fan-out and Tenant-direct branches) do the same — so every dispatch path, not just the job's own default, now names the dedicated `imports` lane instead of falling onto `default`.
