# Implementation Plan: ImportExport Module — Implementation

**Branch**: `067-import-export` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/067-import-export/spec.md`

## Summary

ImportExport's own doc claims tables that already exist — but in Core, with
zero models anywhere. This plan builds `ImportJob`/`ImportRowError`/
`ExportJob` models on Core's existing migrations, a Contract/Service/
Repository stack providing dry-run preview and chunked queued execution,
and wires it as an adapter over each target module's own already-real
`BaseServiceInterface::import()`/`export()` methods — never rewriting
those modules' internal logic.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `maatwebsite/excel` (already used elsewhere per SupportTicket's/Tax's export patterns), Laravel's queue system (`exports`/`imports` named queues, already established per `documentation/ai-context.md`).

**Storage**: MySQL/MariaDB. No new migration — `import_jobs`, `import_row_errors`, `export_jobs` already exist in `Modules/Core/Database/migrations/`.

**Testing**: PHPUnit feature tests under `Modules/ImportExport/tests/Feature` (registered in `phpunit.xml`), including a force-scoping test (file-supplied tenant/vendor ids are always ignored) and a formula-injection-escaping test.

**Target Platform**: Existing Laravel API — Admin/Tenant/Vendor guards; User surface removed (doc's own Guards header never lists it).

**Performance Goals**: `execute()` must never run synchronously in the request cycle — always queued, chunked.

**Constraints**: A file's own `tenant_id`/`vendor_id`-like column values must never be trusted — every created row is force-scoped from the authenticated actor's resolved context. No preview may write to the database. Exported CSV values must never allow formula injection.

**Scale/Scope**: No new migrations. One new Model set (3 models on existing tables), one new Contract/Service/Repository, two new enums, ACL configs for three guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-067-003 force-scopes every created row to the resolved `(tenant_id, vendor_id)`, never trusting file contents — directly closes what would otherwise be a cross-tenant/cross-vendor data-injection vector via a bulk-import file.
- **Principle II (Module-First Architecture)** — `ImportExportService` consumes each target module's own `BaseServiceInterface::import()`/`export()`/`validateImport()` methods (already-implemented, real producer methods) rather than reimplementing per-module import logic — this is the adapter-layer resolution from Clarifications/research.md.
- **Principle III (Convention Over Invention)** — New `ImportJobStatus` (`queued`/`previewing`/`processing`/`completed`/`failed`/`cancelled`) and `ExportJobStatus` (`queued`/`processing`/`completed`/`failed`/`expired`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering per-module-type import/export permission keys.
- **Principle V (Migration Discipline)** — No new migration; existing Core tables are sufficient.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/import-export/...` prefixes.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the force-scoping security test and the formula-injection-escaping test.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/067-import-export/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/ImportExport/App/
├── Enums/
│   ├── ImportJobStatus.php   # NEW
│   └── ExportJobStatus.php   # NEW
├── Models/
│   ├── ImportJob.php          # NEW — maps to Core's existing import_jobs table
│   ├── ImportRowError.php     # NEW — maps to Core's existing import_row_errors table
│   └── ExportJob.php          # NEW — maps to Core's existing export_jobs table
├── Contracts/
│   └── ImportExportServiceInterface.php  # NEW — preview(), execute(), exportModule()
├── Services/
│   └── ImportExportService.php           # NEW — adapter over each module's BaseServiceInterface
├── Jobs/
│   ├── ExecuteImportJob.php   # NEW — queued, chunked, calls target module's import()
│   └── ExecuteExportJob.php   # NEW — queued, calls target module's export()
├── Repositories/
│   ├── ImportJobRepository.php   # NEW — extends CustomBaseRepository
│   └── ExportJobRepository.php   # NEW
├── Http/
│   └── Controllers/
│       ├── Admin/ImportExportController.php    # NEW
│       ├── Tenant/ImportExportController.php   # NEW
│       └── Vendor/ImportExportController.php   # NEW
├── resources/{Admin,Tenant,Vendor}/ImportExport/  # NEW — Resource
└── Providers/ImportExportServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/ImportExport/App/Http/Controllers/User/ImportExportController.php  # REMOVED — out-of-scope stub

Modules/ImportExport/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/ImportExport/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/ImportExport/routes/user-api.php                    # MODIFIED — emptied (no User surface)

Modules/ImportExport/tests/Feature/  # NEW — PreviewValidationTest, ChunkedExecutionTest, ForceScopingTest, FormulaInjectionTest
```

**Structure Decision**: No new migrations — Models map directly onto
Core's already-migrated tables. Full stack added within
`Modules/ImportExport`, consuming each target module's already-real
`BaseServiceInterface` methods rather than duplicating them.
`Modules/ImportExport/tests` must be added to `phpunit.xml`'s testsuites
(confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
