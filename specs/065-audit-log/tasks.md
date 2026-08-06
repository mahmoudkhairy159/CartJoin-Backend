# Tasks: AuditLog â€” Spatie Activity Log Integration

**Prerequisites**: spec.md, plan.md, research.md, data-model.md,
contracts/api-contracts.md, quickstart.md
**Tests**: authored and registered; not executed without user confirmation.

## Phase 1: Foundation

- [X] T001 Add `spatie/laravel-activitylog:^4.0` to `composer.json` and document the dependency in the module plan.
- [X] T002 Rewrite `Modules/AuditLog/Database/migrations/2026_06_20_297000_create_audit_logs_table.php` to the Spatie-compatible `audit_logs` schema with nullable `tenant_id`, indexes, and a working `down()`.
- [X] T003 Register `Modules/AuditLog/tests` as the `AuditLog` PHPUnit suite in `phpunit.xml`.
- [X] T004 Add `Modules/AuditLog/config/acl.php`, `tenant_acl.php`, and extend `config.php` with queue, redaction, retention, archive, and table settings.
- [X] T005 Remove the customer controller and route from `Modules/AuditLog/routes/user-api.php`; leave Vendor routes empty.
- [X] T006 Extend `Modules/AuditLog/App/Models/AuditLog.php` from Spatie Activity and update `AuditLogFilter.php` for package columns and project filters.

## Phase 2: Queued activity producer [US1]

- [X] T007 [US1] Create `Modules/AuditLog/App/Jobs/PersistAuditLogJob.php` with captured attributes, connection preservation, 3 tries, 60-second timeout, and reported failures.
- [X] T008 [US1] Create `Modules/AuditLog/App/Support/QueuedActivityLogger.php` following the reference logger, adding tenant capture and recursive sensitive-property redaction.
- [X] T009 [US1] Create `Modules/AuditLog/App/Traits/Auditable.php` composing `LogsActivity` with project-default `LogOptions`.
- [X] T010 [US1] Create `Modules/AuditLog/App/Contracts/AuditLogServiceInterface.php` and `Modules/AuditLog/App/Services/AuditLogService.php` for queued record and read/export orchestration.
- [X] T011 [US1] Create `Modules/AuditLog/App/Repositories/AuditLogRepository.php` extending `CustomBaseRepository`, centralizing Admin and Tenant predicates.
- [X] T012 [US1] Add `Modules/AuditLog/tests/Feature/QueuedActivityLoggerTest.php` covering dispatch, redaction, tenant capture, and failure reporting.

## Phase 3: Read-only API [US2]

- [X] T013 [US2] Create shared AuditLog API Resources and pagination collection under `Modules/AuditLog/App/resources/{Admin,Tenant}/AuditLog/`.
- [X] T014 [US2] Create `Modules/AuditLog/App/Http/Controllers/Admin/AuditLogController.php` with index/show/export through the service interface and ACL middleware.
- [X] T015 [US2] Create `Modules/AuditLog/App/Http/Controllers/Tenant/AuditLogController.php` with authenticated-principal tenant scoping and index/show/export.
- [X] T016 [US2] Wire `Modules/AuditLog/routes/admin-api.php` and `tenant-api.php` with `v1/audit-logs` read-only routes; keep user/vendor route files empty.
- [X] T017 [US2] Update `Modules/AuditLog/App/Providers/AuditLogServiceProvider.php` to bind the ActivityLogger override, merge config/ACL, bind interfaces, load migrations, and schedule purge.
- [X] T018 [US2] Add `Modules/AuditLog/tests/Feature/AuditLogControllerTest.php` for guard, permission, route, response-envelope, and immutable-surface behavior.

## Phase 4: Tenant isolation [US3]

- [X] T019 [US3] Implement repository tenant predicates that ignore request `tenant_id`, exclude NULL platform rows for Tenant Admin, and return null for foreign show requests.
- [X] T020 [US3] Add `Modules/AuditLog/tests/Feature/TenantScopingTest.php` covering two tenants, platform rows, forced filters, and cross-tenant 404.

## Phase 5: Retention [US4]

- [X] T021 [US4] Create `Modules/AuditLog/App/Jobs/PurgeAuditLogsJob.php` with bounded archive-then-delete behavior and configured retention/disk/path.
- [X] T022 [US4] Add `Modules/AuditLog/tests/Feature/PurgeAuditLogsJobTest.php` for expired/recent rows and archive-disabled behavior.

## Phase 6: Documentation and verification

- [X] T023 [P] Update `documentation/modules/audit-log.md` to describe the implemented Spatie-compatible architecture, tenant rules, routes, and consumer opt-in.
- [X] T024 [P] Review every new PHP file for `declare(strict_types=1);`, module namespace, response envelope, and ACL-key consistency.
- [X] T025 Run the permitted non-test static checks and mark this task file complete; do not run PHPUnit without confirmation.

## Dependency order

`T001â€“T006` â†’ `T007â€“T012` â†’ `T013â€“T018` â†’ `T019â€“T020` â†’ `T021â€“T022` â†’ `T023â€“T025`.

Parallel work is limited to T023/T024 after implementation because provider,
routes, model, and migration files are shared integration points.
