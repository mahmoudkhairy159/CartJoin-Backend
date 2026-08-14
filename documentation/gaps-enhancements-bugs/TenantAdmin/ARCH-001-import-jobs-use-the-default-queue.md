# [ARCH] Import jobs use the default queue instead of imports

**Module:** TenantAdmin
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Services/TenantAdminService.php:272-281`
- `Modules/TenantAdmin/App/Jobs/ImportTenantAdminsJob.php:18-31`
- `Modules/TenantAdmin/App/Jobs/ImportTenantAdminsJob.php:43-61`
- `Modules/TenantAdmin/App/Jobs/ImportTenantScopedAdminsJob.php:19-34`

**Related code:**
- `Modules/TenantAdmin/App/Imports/TenantAdminsImport.php`
- `config/queue.php`

**Related documentation:**
- `documentation/architecture.md`
- `documentation/ai-context.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md`

## Description

The fan-out and tenant-scoped import classes implement `ShouldQueue`, but neither declares `imports`, and every dispatch omits `onQueue('imports')`. They therefore share the default queue with ordinary background work despite 900-second timeouts and Excel processing.

## Evidence

- Service dispatches both job types without queue selection.
- The parent job dispatches each tenant child without queue selection.
- Neither job constructor/class assigns `$queue` or calls `onQueue`.
- Both jobs use `Queueable`, so absent assignment resolves to the connection's default queue.
- Project architecture reserves the `imports` queue for this workload class.

## Expected behavior

All tenant-admin import orchestration and workbook processing is routed to `imports`, with workers/timeouts scaled independently from normal application work.

## Actual behavior

Imports run on `default` and can monopolize workers intended for unrelated jobs.

## Why it matters

A large platform import fans out one long-running job per active tenant and can delay notifications, domain events, and other default-queue work.

## Root cause

The import was made asynchronous without completing the named-queue routing convention at either dispatch level.

## Reproduction / Failure scenario

1. Trigger a Platform Admin tenant-admin import.
2. Inspect the queued parent and tenant child payloads.
3. Each has the default queue because no queue is assigned.
4. Run a worker consuming `default`; it processes every import job there.

## Suggested direction

Assign `imports` in constructors or at every dispatch, including child fan-out, and configure dedicated worker concurrency/retry monitoring.

## Tests required

- Parent and tenant child jobs assert `imports` queue assignment.
- Fan-out preserves `imports` on every child.
- Tenant context initialization and cleanup still work on the dedicated worker.
- Failure/retry status remains observable.

## Dependencies / Related findings

- [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md)

## Recommendation

Correct queue routing before enabling bulk imports at scale.

## Acceptance criteria

- Both import job classes always enter the `imports` queue.
- No child fan-out silently falls back to `default`.
- Worker configuration and monitoring cover the named queue.
- Queue-routing regression tests are present.

## Review status update

Fixed on 2026-08-14. `ImportTenantAdminsJob` and `ImportTenantScopedAdminsJob` both now declare `public string $queue = 'imports'` and call `$this->onQueue('imports')` in their constructors (belt-and-suspenders), and every dispatch site — `TenantAdminService::import()` and the parent job's per-tenant fan-out — chains an explicit `->onQueue('imports')` too, so no dispatch path can silently fall back to `default`.

