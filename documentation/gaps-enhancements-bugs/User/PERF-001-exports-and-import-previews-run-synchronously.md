# [PERF] Exports and import previews run synchronously

**Module:** User
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Services/UserService.php:160-193`
- `Modules/User/App/Services/UserService.php:232-260`
- `Modules/User/App/Http/Controllers/Admin/UserController.php:233-276`
- `Modules/User/App/Http/Controllers/Tenant/UserController.php:263-315`

**Related code:**
- `Modules/User/App/Exports/UsersExport.php:11-36`
- `Modules/User/App/Imports/UsersImportPreview.php:13-30`

**Related documentation:**
- `.specify/memory/constitution.md:117-128`
- `documentation/architecture.md:257-268`
- `documentation/architecture.md:313-323`
- `documentation/workflows/user-management.md:45-71`

**Related specs:**
- `specs/029-user-audit/spec.md` — previously described export/import as queued/compliant despite synchronous paths

## Description

Both Admin and Tenant export endpoints generate and download the XLSX within the API request via `Excel::download()`. Both validation endpoints synchronously parse the entire uploaded workbook via `Excel::import()` before responding. Chunk reading limits memory per chunk but does not move CPU, database, S3/local I/O, or response duration off the API worker.

## Evidence

- `export()` counts rows and directly returns `Excel::download()`.
- `validateImport()` stores, parses, summarizes, and deletes the file in the request call.
- Controllers directly return those service results.
- The constitution requires long-running imports/exports to run through queued jobs; architecture reserves `exports` and `imports` queues.

## Expected behavior

Large export and preview work returns an accepted job identifier quickly, executes on the appropriate named queue, and exposes authorized progress/result retrieval with expiry and cleanup.

## Actual behavior

An API worker remains occupied until workbook generation or complete preview parsing finishes, and request timeout controls success.

## Why it matters

Large customer datasets or repeated 10 MB previews can exhaust API workers, increase tenant-wide latency, and fail at proxy/PHP timeouts even though chunked processing is used internally.

## Root cause

Chunking was treated as equivalent to asynchronous execution, and the endpoint contract remained a direct binary/summary response.

## Reproduction / Failure scenario

1. Populate a tenant with a large customer set or upload the maximum-size workbook.
2. Call export or import validation concurrently several times.
3. Each request holds its API worker for the full Excel workload.
4. Other requests queue behind workers or the long request times out without a durable result.

## Suggested direction

Queue export generation on `exports` and preview parsing on `imports`; persist tenant/actor-scoped job status, provide authorized polling/download, use expiring artifacts, and enforce per-actor concurrency/rate limits.

## Tests required

- Endpoints return promptly with job IDs and do not execute Excel work inline.
- Jobs restore tenant context and use their designated queue.
- Status/download access is actor- and tenant-authorized.
- Failure, expiry, retry, and artifact cleanup are observable and idempotent.

## Affected modules

- BaseModule queue/result conventions and platform worker capacity.

## Dependencies / Related findings

- [ARCH-001](ARCH-001-import-jobs-run-on-the-default-queue.md)

## Recommendation

Schedule for next release — move unbounded workbook work off production API workers.

## Acceptance criteria

- No export or preview parses/generates a workbook inside an HTTP request.
- Work runs on the correct named queue with tenant/actor context.
- Results are authorized, expiring, and cleanly recoverable after failure.
- Load-oriented tests demonstrate bounded request latency.

## Resolution (2026-08-11)

Both `UserService::export()` and `UserService::validateImport()` now only validate input, persist a `user_export_jobs` row, and dispatch a queued job — the request returns `202 Accepted` with a `job_id` immediately.

- **New table** `user_export_jobs` (`Modules/User/Database/migrations/2026_08_11_170000_create_user_export_jobs_table.php`): tracks both export and import-preview jobs (`type`), status (`QUEUED`/`PROCESSING`/`COMPLETED`/`FAILED`/`EXPIRED`), the requesting actor (`requester_guard` + `requester_id`), tenant scope, and result (`file_path`/`row_count` for exports, `stats_snapshot` for preview), plus `expires_at`.
- **New jobs**: `Modules/User/App/Jobs/GenerateUsersExportJob.php` (queue `exports`, generates and stores the XLSX via `Excel::store`) and `Modules/User/App/Jobs/GenerateUsersImportPreviewJob.php` (queue `imports`, runs the dry-run parse). Both use `RunsWithoutTenancy` since tenant scope travels explicitly through the filters/params, and both use `DB::transaction()` + `lockForUpdate()` to make retries idempotent (a job already in a terminal state is a no-op).
- **New endpoints** (Admin + Tenant, same route names in both `admin-api.php`/`tenant-api.php`):
  - `GET /users/export/{job}/status`, `GET /users/export/{job}/download`
  - `GET /users/import/validate/{job}/status`
  - Reuse the existing `users.export`/`users.import` permission keys — no new ACL entries needed.
- **Authorization**: `UserExportJob::belongsToRequester()` scopes status/download strictly to the guard+id that created the job (`UserService::findOwnedExportJob()`); an unowned or missing job returns the same "not found" payload (no existence leak), matching the tenant-isolation 404-not-403 convention.
- **Expiry/cleanup**: completed jobs get `expires_at = now() + user.export_job_expiry_hours` (24h default, `Modules/User/config/config.php`). `php artisan users:prune-export-jobs` (`Modules/User/App/Console/Commands/PruneUserExportJobsCommand.php`) deletes the stored file and marks the row `EXPIRED`; scheduled hourly via `UserServiceProvider::registerCommandSchedules()`.
- `UserServiceInterface` gained `showExportJob()`/`downloadExportJob()`; `export()`/`validateImport()` gained optional `$requesterGuard`/`$requesterId` trailing params (backward compatible — `BaseServiceInterface` only requires the original params).

**Not yet done / follow-up:** no automated test coverage was added for this change (module has no existing Feature test scaffold for export/import to extend) — see `## Tests required` above; a follow-up should add `Bus::fake()` request-latency/dispatch assertions plus actor-scoping and expiry tests before this is considered fully closed out per the acceptance criteria's "load-oriented tests" bullet.
