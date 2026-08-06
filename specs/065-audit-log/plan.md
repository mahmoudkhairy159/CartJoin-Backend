# Implementation Plan: AuditLog — Spatie Activity Log Integration

**Branch**: `065-audit-log` | **Date**: 2026-08-06 | **Spec**: [spec.md](spec.md)

## Reference-system alignment

The implementation follows `D:/10-Wardlin/enverdian-back-end/Modules/ActivityLogger`:

- `spatie/laravel-activitylog:^4.0` owns event capture and model contracts.
- The module replaces the container’s `ActivityLogger` with a queued subclass.
- The job persists captured model attributes, preserves the connection name,
  retries three times, and reports failures.
- The module Activity model extends Spatie’s Activity model and adds the project
  filter and tenant dimension.
- Consumer models opt into `LogsActivity`/`LogOptions`; this feature supplies a
  project-default `Auditable` wrapper but does not retrofit consumers.

## Technical context

PHP 8.2, Laravel 12, modular monolith, MySQL/SQLite test database, Prettus
repositories, EloquentFilter, PHPUnit 11, and the project’s custom JWT/RBAC
middleware. No native database enum is used. The activity `event` is a string,
matching the reference package and Principle III.

## Constitution check

- **I**: Repository methods require the authenticated tenant ID for Tenant
  reads; `tenant_id` is never accepted from request input.
- **II**: Controller → Service interface → Service → Repository → Model.
- **III**: String package event values are used because the upstream package
  contract is open-ended; no database enum is introduced.
- **IV**: Admin/Tenant ACL catalogs use kebab-case keys; User/Vendor are absent.
- **V**: The existing migration is rewritten compatibly with the live scaffold;
  its `down()` drops only the module table.
- **VI**: Routes use `api/{admin,tenant}/v1/audit-logs` and the standard
  response envelope; API is read-only.
- **VII**: Feature tests are authored and registered, but not executed per
  repository instructions.

## Files

```text
composer.json                                      # add Spatie dependency
phpunit.xml                                        # register AuditLog suite
Modules/AuditLog/Database/migrations/*              # Spatie-compatible schema
Modules/AuditLog/App/Models/AuditLog.php            # extends Spatie Activity
Modules/AuditLog/App/Support/QueuedActivityLogger.php
Modules/AuditLog/App/Jobs/PersistAuditLogJob.php
Modules/AuditLog/App/Jobs/PurgeAuditLogsJob.php
Modules/AuditLog/App/Traits/Auditable.php
Modules/AuditLog/App/{Contracts,Services,Repositories}/
Modules/AuditLog/App/Http/Controllers/{Admin,Tenant}/AuditLogController.php
Modules/AuditLog/App/resources/{Admin,Tenant}/AuditLog/*
Modules/AuditLog/App/Providers/AuditLogServiceProvider.php
Modules/AuditLog/config/{config,acl,tenant_acl}.php
Modules/AuditLog/routes/{admin,tenant,user}-api.php
Modules/AuditLog/tests/Feature/*
```

## Query and tenant design

`AuditLogRepository::getAllForAdmin()` accepts validated filters and returns a
builder. `getAllForTenant($tenantId, $filters)` applies the tenant predicate
after discarding any incoming `tenant_id`. `findForTenant()` repeats that
predicate so show routes cannot bypass list scoping. Export uses the same
builder and returns a read-only JSON representation.

## Queue and redaction design

The queued logger copies the Activity model attributes before dispatch. It
derives `tenant_id` from the subject when present, captures request metadata,
and recursively removes configured sensitive property keys. The job creates
the configured Activity model with `forceFill()` and saves it. `failed()` uses
`report($exception)` exactly as the reference implementation.

## Schedule and retention

`AuditLogServiceProvider::configureSchedules()` schedules the purge job monthly
on the configured maintenance queue. The job archives each bounded chunk to a
configurable disk/path if enabled, then deletes that chunk.
