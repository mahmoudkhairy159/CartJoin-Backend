# Implementation Plan: AuditLog Module — Implementation

**Branch**: `065-audit-log` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/065-audit-log/spec.md`

## Summary

AuditLog's model/migration/filter already match the doc's schema; this plan
adds the async recording mechanism (`record()`, queued), a reusable
`Auditable` trait, immutable (read-only) Admin/Tenant query+export
endpoints, and the monthly purge job — but explicitly does not retrofit any
of the 9 documented consumer modules to actually use the trait, matching
this rollout's established shared-mechanism-scoping precedent (055).

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filter already exists), Laravel's queue system — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — `audit_logs` already exists with the correct schema.

**Testing**: PHPUnit feature tests under `Modules/AuditLog/tests/Feature` (registered in `phpunit.xml` if not already present).

**Target Platform**: Existing Laravel API — Admin/Tenant guards only; User surface removed; Vendor surface stays empty (Phase 2, per the doc).

**Performance Goals**: `record()` must return without waiting for the DB write (queued dispatch).

**Constraints**: No `store`/`update`/`destroy` route may exist for `AuditLog` anywhere. Redacted field names must never appear in stored `old_values`/`new_values`.

**Scale/Scope**: One new Contract/Service/Repository set, one new enum, one reusable trait, one scheduled purge job, ACL configs for two guards, no new migrations, no retrofit of any other module.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-065-004 force-scopes every Tenant Admin query to their own resolved `tenant_id`; `NULL` (platform-wide) rows are never returned to a Tenant Admin.
- **Principle II (Module-First Architecture)** — Full Controller→Service→Repository→Contract stack; the `Auditable` trait is a producer-owned reusable mechanism, not applied to any consumer in this pass.
- **Principle III (Convention Over Invention)** — New `AuditLogEvent` backed enum (`created`/`updated`/`deleted`/`restored`/`custom`) with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering `audit_logs.view`/`audit_logs.export`; no Vendor/User ACL, confirmed correctly out of scope.
- **Principle V (Migration Discipline)** — No new migration.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant}/v1/audit-logs` prefixes; only `index`/`show`/`export` — no write verbs exist.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including a redaction test and a queued-dispatch test.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/065-audit-log/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/AuditLog/App/
├── Enums/
│   └── AuditLogEvent.php            # NEW — created/updated/deleted/restored/custom
├── Contracts/
│   └── AuditLogServiceInterface.php # NEW — record()
├── Services/
│   └── AuditLogService.php          # NEW — dispatches the queued write job
├── Jobs/
│   ├── RecordAuditLogJob.php         # NEW — the actual DB write, queued
│   └── PurgeAuditLogsJob.php         # NEW — scheduled monthly
├── Traits/
│   └── Auditable.php                 # NEW — reusable, not applied to any consumer in this pass
├── Repositories/
│   └── AuditLogRepository.php        # NEW — extends CustomBaseRepository
├── Http/
│   └── Controllers/
│       ├── Admin/AuditLogController.php   # NEW (index/show/export)
│       └── Tenant/AuditLogController.php  # NEW (index/show/export)
├── resources/{Admin,Tenant}/AuditLog/  # NEW — Resource + Collection
└── Providers/AuditLogServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/AuditLog/App/Http/Controllers/User/AuditLogController.php  # REMOVED — out-of-scope stub

Modules/AuditLog/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/AuditLog/routes/{admin,tenant}-api.php  # MODIFIED — wire real routes
Modules/AuditLog/routes/user-api.php             # MODIFIED — emptied (no User surface)
Modules/AuditLog/routes/vendor-api.php            # UNCHANGED — correctly empty (Phase 2)

Modules/AuditLog/tests/Feature/  # NEW — RecordingTest, RedactionTest, ImmutableAccessTest, TenantScopingTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/AuditLog`; zero changes to any of the 9 documented consumer
modules. `Modules/AuditLog/tests` must be added to `phpunit.xml`'s
testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
