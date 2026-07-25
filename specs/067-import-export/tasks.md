# Tasks: ImportExport Module — Implementation

**Input**: Design documents from `/specs/067-import-export/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Dry-Run Preview, US2 = Chunked Queued Execution, US3 = Force-Scoped Row Creation, US4 = Row-Error Reporting, US5 = Export Execution.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `067-import-export` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/ImportExport/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/ImportExport/App/Enums/{ImportJobStatus,ExportJobStatus}.php` — backed enums with the standard helper set
- [ ] T004 Create `Modules/ImportExport/App/Models/{ImportJob,ImportRowError,ExportJob}.php` mapping onto Core's existing `import_jobs`/`import_row_errors`/`export_jobs` tables, with enum casts
- [ ] T005 Remove `Modules/ImportExport/App/Http/Controllers/User/ImportExportController.php` and empty `Modules/ImportExport/routes/user-api.php` (no User surface per doc's Guards header)

---

## Phase 2: US1 — Dry-Run Preview

**Goal**: A preview never writes to the database and returns exact row-level errors.

- [ ] T006 [US1] Create `Modules/ImportExport/App/Contracts/ImportExportServiceInterface.php`
- [ ] T007 [US1] Create `Modules/ImportExport/App/Repositories/{ImportJobRepository,ExportJobRepository}.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Implement `ImportExportService::preview()` — resolves the target module's own `BaseServiceInterface` from a registry, calls its `validateImport()`, returns row errors with zero writes
- [ ] T009 [US1] Feature test: a file with known bad rows returns exact row numbers/reasons; zero DB writes occur during preview, in `Modules/ImportExport/tests/Feature/PreviewValidationTest.php` (depends on T006-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Chunked Queued Execution

**Goal**: A large import never blocks the request and its progress is pollable.

- [ ] T010 [US2] Create `Modules/ImportExport/App/Jobs/ExecuteImportJob.php` (queued) — processes the file in chunks, calls the target module's `import()` per chunk, updates `processed_rows`/`error_count`, transitions `status`
- [ ] T011 [US2] Implement `ImportExportService::execute()` — creates the `ImportJob` row, dispatches `ExecuteImportJob`, returns immediately
- [ ] T012 [US2] Feature test: the creating request returns immediately with a job id; polling the job mid-run shows increasing `processed_rows`; a mid-chunk failure sets `status = failed` with an accurate `processed_rows` (never falsely `completed`), in `Modules/ImportExport/tests/Feature/ChunkedExecutionTest.php` (depends on T010-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Force-Scoped Row Creation

**Goal**: A file's own contents can never override the actor's resolved tenant/vendor scope.

- [ ] T013 [US3] In `ExecuteImportJob`, force-overwrite any `tenant_id`/`vendor_id`-like field on every row with the job's own resolved `(tenant_id, vendor_id)` before calling the target module's `import()`
- [ ] T014 [US3] Feature test: a file containing a different tenant's/vendor's id in any column never results in a created row under that other scope — every row belongs to the importing actor's own resolved scope, in `Modules/ImportExport/tests/Feature/ForceScopingTest.php` (depends on T013)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Row-Error Reporting

**Goal**: A failed import produces a downloadable error file that never leaks another tenant's data.

- [ ] T015 [US4] Implement the error-file download endpoint, generating a file from the job's `ImportRowError` rows
- [ ] T016 [US4] Feature test: the error file for a Vendor Admin's own import contains no identifier belonging to another tenant or vendor, in `Modules/ImportExport/tests/Feature/ForceScopingTest.php` (depends on T015)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Export Execution

**Goal**: Exports run queued and are safe against formula injection.

- [ ] T017 [US5] Create `Modules/ImportExport/App/Jobs/ExecuteExportJob.php` (queued, runs on the `exports` queue) — calls the target module's own `export()`, escapes any cell value starting with `=`/`+`/`-`/`@`
- [ ] T018 [US5] Implement `ImportExportService::exportModule()` — creates the `ExportJob` row, dispatches `ExecuteExportJob`, returns immediately; generates a signed, time-limited download URL on completion
- [ ] T019 [US5] Feature test: an exported file's formula-injection-risk values are escaped and never execute as a formula when opened in a spreadsheet application, in `Modules/ImportExport/tests/Feature/FormulaInjectionTest.php` (depends on T017-T018)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T020 Create `Modules/ImportExport/config/{acl,tenant_acl,vendor_acl}.php` registering per-module-type `import_export.{module}` permission keys
- [ ] T021 Register configs + bind `ImportExportServiceInterface` in `ImportExportServiceProvider`
- [ ] T022 Create `Modules/ImportExport/App/Http/Controllers/{Admin,Tenant,Vendor}/ImportExportController.php` and wire all three route files
- [ ] T023 Create `Modules/ImportExport/App/resources/{Admin,Tenant,Vendor}/ImportExport/*Resource*.php`
- [ ] T024 Feature test: guard + permission matrix across all three surfaces; requesting a not-yet-`import()`-overriding module returns the doc's own "not supported" reason rather than crashing, in `Modules/ImportExport/tests/Feature/ImportExportControllerTest.php` (depends on T020-T023)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T025 [P] Run `./vendor/bin/pint` against all new `Modules/ImportExport` files
- [ ] T026 Run `specs/067-import-export/quickstart.md` scenarios end-to-end
- [ ] T027 Correct `documentation/modules/media-upload.md` and `documentation/modules/import-export.md`: note that `import_jobs`/`import_row_errors`/`export_jobs` physically live in `Modules/Core`, owned in business logic by ImportExport; update the stale "Scaffolded" status banner
- [ ] T028 Update `specs/SPEC-KIT-BACKLOG.md` row for `067-import-export` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — preview underlies execution's own validation reuse.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US2 (force-scoping happens inside the execution job).
- **US4 (Phase 5)**: Depends on US2/US3 (error rows come from execution).
- **US5 (Phase 6)**: Independent of US1-US4, can run in parallel.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (preview) → US2 (chunked execution) — the core.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (force-scoping) — the single most security-critical requirement; validate with quickstart.md scenario 3 before proceeding further.
4. US4 (error reporting) → US5 (export) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out ImportExport end to end.
