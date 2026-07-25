# ImportExport Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 067
> **Module**: `Modules/ImportExport/`

## Overview

ImportExport provides a unified framework — template registry, dry-run
validation preview, chunked queued execution, row-error reporting, and
per-guard scoping — for the bulk data movement that today happens
piecemeal, module by module, via each module's own `BaseServiceInterface::
import()`/`export()` methods.

## Problem / Current State

`Modules/ImportExport/` is a 100% scaffold: zero migrations, zero
Contracts/Services/Repositories, and only a default Laravel resource-stub
User `apiResource` route, despite the doc's own "Guards" header listing
only `admin-api`/`tenant-api`/`vendor-api` — no `user-api` at all. This
stray route/stub is removed, matching the pattern already established for
Dashboard (063) and AuditLog (065).

**Major discovery — the schema already exists, in a third module.** The
`ImportJob`/`ImportRowError`/`ExportJob` tables this doc claims as its own
models already exist as real, already-migrated tables — but in
`Modules/Core/Database/migrations/` (`create_import_jobs_table`,
`create_import_row_errors_table`, `create_export_jobs_table`), not in
`ImportExport` itself. This is a third, physically-real ownership claim
distinct from both this doc's own claim and MediaUpload's (066, already
speced this session) equally-mistaken claim to the same conceptual tables.
Confirmed via code search: **zero Eloquent models exist anywhere** for any
of the three tables, despite the migrations being genuinely real. This spec
treats Core's already-migrated tables as the physical schema, and builds
ImportExport's own Model/Contract/Service/Repository layer directly on top
of them — no new migration is needed for job tracking.

**Resolving the doc's own open decision toward the smaller option.** The
Business Feature Brief poses an explicit open question: unify existing
piecemeal per-module import/export pipelines into one schema, or build an
adapter/orchestration layer over them? Those piecemeal pipelines already
exist and are real — every module's `BaseServiceInterface` (from
`Modules/BaseModule`, confirmed real in `055-base-module-audit`) already
defines `import()`/`export()`/`validateImport()` methods, defaulting to
`BadMethodCallException` unless a module explicitly overrides them (e.g.
`Tax`, `Admin` already do, per earlier tiers). This spec resolves toward
the **adapter layer**: ImportExport tracks job status/progress/row-errors
generically and wraps calls to each module's *own already-implemented*
`import()`/`export()` methods asynchronously via a queued job — it does
not rewrite any module's internal import/export logic.

## Outcome

`Modules/ImportExport` gains `ImportJob`/`ImportRowError`/`ExportJob`
Eloquent models (mapped onto Core's existing tables), a Contract/Service/
Repository stack providing dry-run preview, chunked queued execution
wrapping each target module's own `BaseServiceInterface::import()`/
`export()`, row-error reporting via a downloadable file, and
force-scoped `(tenant, vendor)` row creation regardless of file contents —
across Admin/Tenant/Vendor surfaces (no User surface, correcting the
current stray stub).

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Any registered import/export type, cross-tenant | All tenants |
| Tenant Admin | `tenant-api` | Tenant-scoped types (products, inventory, users) | Own tenant |
| Vendor Admin | `vendor-api` | Own-catalog types (products, stock, prices) | Own vendor + active (approved) tenant workspace |

## User Stories

- As a **Vendor Admin**, I want to bulk-import 5,000 products and see row-level errors before anything is written, so that a typo in row 3,000 doesn't silently corrupt my catalog.
- As a **Tenant Admin**, I want to poll an import job's progress, so that I know it's actually working on a large file, not stuck.
- As a **Vendor Admin**, I want every row I import to be force-scoped to my own vendor and current tenant regardless of what the file itself contains, so that a malformed or malicious file can never create data under another vendor's or tenant's identity.

## Functional Requirements

### Dry-Run Preview

**REQ-067-001**: `ImportExportServiceInterface::preview(string $module, UploadedFile $file, int $tenantId, ?int $vendorId): array` validates every row (via the target module's own `BaseServiceInterface::validateImport()`) and returns row-level errors **before any write occurs**.
- Acceptance: A file with errors on specific rows returns those exact row numbers and reasons; zero database writes happen during preview.

### Chunked Queued Execution

**REQ-067-002**: `ImportExportServiceInterface::execute(int $importJobId): void` (queued) processes the file in chunks, calling the target module's own `import()` method per chunk, updating `processed_rows`/`error_count` as it progresses, and marking `status = completed`/`failed` at the end — never running synchronously in the request cycle.
- Acceptance: A large file's import job progress (`processed_rows`/`total_rows`) is pollable mid-run via the job's own read endpoint; the request that created the job returns immediately with a job id.

### Force-Scoped Row Creation

**REQ-067-003**: Every row created by an import is force-scoped to the resolved `(tenant_id, vendor_id)` from the authenticated actor's context — a `tenant_id`/`vendor_id` value present in the file itself is always ignored, never trusted.
- Acceptance: A Vendor Admin's import file containing a different vendor's or tenant's id in any column never actually creates a row under that other vendor/tenant — every created row belongs to the importing actor's own resolved scope.

### Row-Error Reporting

**REQ-067-004**: A failed/partially-failed import produces a downloadable error file listing each failed row's number, field, and message (matching `ImportRowError`'s existing schema) — without exposing another tenant's identifiers anywhere in that file (per the doc's own rule).
- Acceptance: The error file for a Vendor Admin's own import never contains a record, SKU, or identifier belonging to another tenant or vendor.

### Export Execution

**REQ-067-005**: `ImportExportServiceInterface::exportModule(string $module, array $filters, int $tenantId, ?int $vendorId): ExportJob` queues an export on the `exports` queue (matching this codebase's established named-queue convention), delivering the result via a signed, time-limited URL; exported CSV values are escaped against formula injection (leading `=`, `+`, `-`, `@` characters neutralized).
- Acceptance: An exported CSV opened in a spreadsheet application never executes an injected formula from a field value that started with `=`, `+`, `-`, or `@`.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Guards" header never listing `user-api` at all | Scope/doc mismatch | Low |
| `ImportJob`/`ImportRowError`/`ExportJob` tables are claimed by this doc, by MediaUpload's doc, and physically exist in a third module (Core) — with zero models anywhere | Documentation drift (three-way ownership conflict) | Resolved — Core treated as physical schema owner, this module owns the business logic |
| No `ImportJobStatus`/`ExportJobStatus` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |

## Success Criteria

- No import ever writes a row before its dry-run preview has validated every row.
- A large import's progress is observable without blocking the request that started it.
- A file's own contents can never override the actor's resolved tenant/vendor scope.
- An exported CSV never contains an executable spreadsheet formula injected from data.

## Tenant Isolation Rules

- `import_jobs`/`export_jobs`/`import_row_errors` are all tenant-scoped via
  `tenant_id`, always resolved from context, never the request body or file
  contents.
- Vendor-guard imports/exports are dual-scoped (`vendor_id` + resolved
  `tenant_id` + `tenant_vendors.approved`), mirroring the pattern
  established throughout this rollout.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ImportJob` | A bulk-import execution against one target module | Yes |
| `ImportRowError` | A per-row validation/execution failure within an import job | Yes (via parent) |
| `ExportJob` | A bulk-export execution against one target module | Yes |

## Reference Modules

- `BaseModule` (already real, `055-base-module-audit`) — the existing `BaseServiceInterface::import()`/`export()`/`validateImport()` contract this spec's adapter layer wraps rather than replaces.
- `MediaUpload` (`066-media-upload`) — the sibling spec this session that resolved the identical three-way table-ownership question toward the same conclusion (Core is the physical owner; the conceptually-correct module owns the business logic).

## Documentation Sources

- `documentation/modules/import-export.md`
- `.specify/memory/constitution.md`
- `Modules/Core/Database/migrations/2026_06_20_298300_create_import_jobs_table.php` (and its two siblings — the confirmed real physical schema)
- `specs/066-media-upload/spec.md` (the sibling three-way-ownership resolution this spec mirrors)

## Edge Cases

- A module with no `import()`/`export()` override (still throwing
  `BadMethodCallException` from `BaseService`'s default) is requested as an
  import/export target — `preview()`/`execute()` catch this and return the
  doc's own "not supported for this module" reason, rather than crashing.
- An import job that fails partway through a chunk — `processed_rows`
  reflects exactly how many rows were actually committed before the
  failure; the job's `status` becomes `failed`, not silently `completed`
  with a misleadingly low error count.

## Assumptions

- Per the doc's own open decision, this spec builds the adapter/
  orchestration layer, not a unified schema migration forcing every module
  to route its import/export logic through ImportExport directly — the
  smaller, non-invasive option (see Problem/Current State).
- File-template registry (doc's own listed TODO, "Add file templates per
  module and locale") is a smaller, independently addable follow-up, not
  required to close this spec's core gap.
- Rollback (doc's own listed TODO, "Standardize import preview, commit, and
  rollback flow") is scoped to preview-then-commit only in this pass — a
  full mid-execution rollback mechanism for a partially-completed chunked
  import is a larger follow-up.

## Dependencies

- **Requires**: `Core` (already real, supplies the physical `import_jobs`/`import_row_errors`/`export_jobs` tables), `BaseModule` (already real, supplies the `import()`/`export()`/`validateImport()` contract this spec wraps).
- **Enables**: Any module that already overrides `BaseServiceInterface::import()`/`export()` can be registered as an ImportExport target without further changes to that module itself.

## Out of Scope

- A unified schema migration replacing every module's own `BaseService::import()`/`export()` implementation — resolved toward the adapter layer instead (see Assumptions).
- A file-template registry per module/locale — doc's own listed TODO, smaller independent follow-up.
- Mid-execution rollback for a partially-completed chunked import — doc's own listed TODO, larger follow-up beyond this pass.
- Retrofitting every module to add an `import()`/`export()` override if it doesn't have one yet — this spec only orchestrates modules that already have one; adding new overrides to specific modules is separate, per-module follow-up work.

## Clarifications

_(none — the doc's own open decision already frames both options clearly
enough to resolve without further questions, and this rollout's own
`066-media-upload` precedent this same session directly informs the
three-way table-ownership resolution)_
