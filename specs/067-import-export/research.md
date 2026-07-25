# Research: ImportExport Module Implementation

## R1 — Confirming the three-way table-ownership conflict

**Decision**: Treat `Modules/Core/Database/migrations/` as the physical
schema owner; ImportExport owns the Models/business logic on top.

**Evidence**: `create_import_jobs_table`, `create_import_row_errors_table`,
`create_export_jobs_table` all exist as real migrations inside
`Modules/Core`. Neither `documentation/modules/import-export.md` nor
`documentation/modules/media-upload.md` (066) mentions Core as the schema
owner — both independently claim the same conceptual tables as their own.
A repo-wide search confirms zero Eloquent models exist for any of the
three tables.

**Rationale**: This is the same resolution direction as `066-media-upload`'s
own three-way conflict — pick the module whose actual documented business
logic (not just table-name mentions) genuinely matches the tables' purpose.
`ImportJob`/`ExportJob`/`ImportRowError` track generic bulk-operation job
state — that is ImportExport's stated core responsibility ("asynchronous
CSV/XLSX import and export workflows... tenant-scoped, actor-tracked, and
auditable"), unlike MediaUpload's genuinely distinct media-registry scope.

## R2 — Adapter layer over unified schema migration

**Decision**: ImportExport wraps each target module's own
`BaseServiceInterface::import()`/`export()`/`validateImport()` methods,
rather than requiring every module to migrate its logic into ImportExport
directly.

**Evidence**: `Modules/BaseModule/App/Services/BaseService.php` (confirmed
real in `055-base-module-audit`) already defines these three methods with
a fail-fast `BadMethodCallException` default — several modules already
override them (e.g. `Tax`, `Admin`, per earlier tiers' own audits).

**Rationale**: The doc's own open decision poses exactly this choice.
Building a unified schema migration would mean touching every module that
already has a working `export()`/`import()` implementation — a much larger,
riskier scope than orchestrating calls to logic that already works. The
adapter approach also means any *future* module that adds an `import()`/
`export()` override automatically becomes usable through ImportExport with
zero changes to ImportExport itself.

**Alternatives considered**: Force every module to migrate to a new,
ImportExport-owned import/export contract — rejected; this would touch
potentially a dozen already-implemented, already-tested modules just to
satisfy an orchestration layer's convenience, a poor scope trade for a
gap-closing spec.

## R3 — Force-scoping regardless of file contents

**Decision**: `execute()`'s per-row processing always overwrites/injects
the resolved `(tenant_id, vendor_id)` onto every row before calling the
target module's `import()`, regardless of what the uploaded file itself
contains in any column resembling a tenant or vendor identifier.

**Rationale**: Directly matches the doc's own explicit MVP acceptance
criterion: "every created row is force-scoped to `(vendor, tenant)`
regardless of file contents (file can never inject another tenant_id)."
This is the single most security-critical requirement in this spec — a
bulk-import endpoint is exactly the kind of surface where a naive
"trust the file" implementation could become a severe cross-tenant data
injection vector.

## R4 — Formula injection escaping on export

**Decision**: Any exported cell value starting with `=`, `+`, `-`, or `@`
is prefixed with a single quote (or otherwise neutralized per the target
export format's own safe-escaping convention) before being written to the
output file.

**Rationale**: Directly matches the doc's own listed risk ("formula
injection in exported CSV") — a well-known CSV/Excel security issue where
a cell value like `=cmd|'/c calc'!A1` can execute when opened in a
spreadsheet application.

## R5 — Preview never writes

**Decision**: `preview()` calls only `validateImport()` (the read-only
validation method already on `BaseServiceInterface`), never `import()`
itself.

**Rationale**: Matches the doc's own MVP acceptance criterion exactly
("dry-run returns row-level errors before any write") and reuses the
existing, already-real `validateImport()` contract rather than inventing a
parallel validation mechanism.
