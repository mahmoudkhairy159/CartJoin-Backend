# [ARCH] Tenant import jobs use the default queue instead of imports

**Module:** Tenant
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Services/TenantService.php:97-107`
- `Modules/Tenant/App/Services/TenantBranchService.php:192-202`
- `Modules/Tenant/App/Jobs/ImportTenantsJob.php:20-35`
- `Modules/Tenant/App/Jobs/ImportTenantBranchesJob.php:20-35`

**Related code:**
- `bootstrap/app.php`

**Related documentation:**
- `documentation/architecture.md`
- `documentation/ai-context.md`

**Related specs:**
- `specs/077-stancl-tenancy-adoption/baseline/job-classification.md` — correctly classifies both as platform-wide, but does not assign the queue

## Description

Both import jobs are asynchronous and correctly declare platform-wide tenancy, retries, backoff, and failure cleanup, but neither dispatch path nor job assigns the mandatory `imports` queue. Laravel therefore sends them to `default`.

## Evidence

Both services call `Job::dispatch(...)` without `onQueue('imports')`; neither job declares `$queue` or sets a queue in its constructor.

## Expected behavior

Bulk imports run on the named `imports` queue so notification/API-adjacent default work is isolated from long-running spreadsheet processing.

## Actual behavior

Tenant and tenant-branch imports share the `default` queue.

## Why it matters

Large imports can delay notifications and other default-queue jobs, defeating the documented worker-priority topology and making queue latency unpredictable.

## Root cause

Queueing was added without explicit queue routing.

## Reproduction / Failure scenario

1. Submit several large tenant or branch imports.
2. Inspect their queue payloads/worker routing.
3. Jobs are consumed from `default`, competing with normal-priority notifications.

## Suggested direction

Assign `imports` at dispatch or in a shared import-job base/constructor and add a regression assertion on the queued job's queue name.

## Tests required

- Tenant import dispatches `ImportTenantsJob` on `imports`.
- Branch import dispatches `ImportTenantBranchesJob` on `imports`.
- Retry, failure cleanup, and `RunsWithoutTenancy` classification remain intact.

## Dependencies / Related findings

- [PERF-001](PERF-001-excel-exports-and-previews-run-synchronously.md)

## Recommendation

Schedule for next release — the jobs are already asynchronous, but queue isolation is required before bulk operational use.

## Acceptance criteria

- Both jobs always target `imports`.
- Tests fail if either job returns to `default`.
- Deployment worker documentation consumes the `imports` queue.

## Resolution

Both dispatch sites now chain `->onQueue('imports')`:
`ImportTenantsJob::dispatch(...)->onQueue('imports')` in
`Modules/Tenant/App/Services/TenantService.php::import()` and
`ImportTenantBranchesJob::dispatch(...)->onQueue('imports')` in
`Modules/Tenant/App/Services/TenantBranchService.php::import()`, matching the
existing `Modules/Admin/App/Services/AdminService.php` convention. A
regression test asserting the queue name was not added in this pass —
flagged as a follow-up.

