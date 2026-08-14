# [DATA] Core closed sets use string and native enum columns

**Module:** Core
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Core/Database/migrations/2026_06_20_298200_create_upload_sessions_table.php:11-25`
- `Modules/Core/Database/migrations/2026_06_20_298300_create_import_jobs_table.php:20-33`
- `Modules/Core/Database/migrations/2026_06_20_298500_create_export_jobs_table.php:20-31`
- `Modules/Core/Database/migrations/2024_04_24_120538_create_core_configs_table.php:14-21`

**Related code:**
- `Modules/Core/App/Models/CoreConfig.php:13-41`
- `Modules/Core/App/Models/ImportJob.php:16-25`
- `Modules/Core/App/Models/ExportJob.php:15-19`

**Related documentation:**
- `AGENTS.md:226-231`
- `documentation/modules/core.md:45-59`

**Related specs:**
- `specs/022-core-audit/spec.md:96-99` — assumed no schema changes were required

## Description

Core's forward operational tables use database-native string enums for upload/import/export status. CoreConfig persists its finite `type` and `section` sets as nullable arbitrary strings backed only by model constants. This contradicts the project's integer-backed enum/tiny-integer convention and leaves Core models without typed status casts.

## Evidence

- Three migrations call `$table->enum(...)`.
- ImportJob/ExportJob expose `status` as an untyped fillable string.
- `core_configs.type` and `section` are nullable strings while the model declares fixed constant sets.
- Repository instructions explicitly prohibit database-native enum columns and reserve values 1+ for backed enums.

## Expected behavior

Closed sets use PHP integer-backed enums, tiny-integer columns, model casts, validation from enum values, and additive reversible migrations.

## Actual behavior

Core mixes native database enums and unconstrained strings, making state evolution database-specific and permitting invalid config type/section values.

## Why it matters

Native enum changes are operationally awkward across MySQL/SQLite, while untyped strings allow states code cannot interpret consistently. These tables are intended as shared infrastructure, so drift propagates to every import/export/upload consumer.

## Root cause

Forward schema scaffolding predates the repository's unified enum convention and was not normalized when models were added.

## Reproduction / Failure scenario

1. Attempt to add a new import status in application code without altering the native enum; writes fail.
2. Insert an unknown CoreConfig section/type directly or through a future path; the database accepts it and public allowlists behave unpredictably.

## Suggested direction

Introduce backed enums and additive migrations that map existing strings to integer values. Make CoreConfig type/section non-null when registry-backed and validate/cast them centrally.

## Tests required

- Every legacy value maps losslessly to an enum.
- Invalid values are rejected in PHP and by database constraints where portable.
- SQLite/MySQL migrations and rollback mappings are deterministic.

## Affected modules

- Core plus future import/export/upload consumers.

## Dependencies / Related findings

- `SEC-001-presigned-uploads-are-unbounded-and-unowned.md`

## Recommendation

Normalize before the forward tables become widely written; migration cost rises sharply afterward.

## Acceptance criteria

- No Core migration uses a database-native enum.
- Closed-set fields cast to integer-backed enums with values starting at 1.
- Existing rows are backfilled through reversible additive migrations.

## Review note

Reviewed on 2026-08-14 and left open. This requires a broader enum/backfill
migration across CoreConfig, upload sessions, import jobs, and export jobs; that
schema conversion was not bundled into the targeted bug-fix patch.
