# Tasks: Reports Module — Implementation

**Input**: Design documents from `/specs/064-reports/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Snapshot Generation Architecture, US2 = Reference Generators, US3 = Scheduled Snapshot Job, US4 = Read and Export Endpoints, US5 = Vendor Dual Scoping.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `064-reports` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Reports/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Reports/App/Models/CommerceReportSnapshot.php`

---

## Phase 2: US1 — Snapshot Generation Architecture

**Goal**: A report type resolves to either a real generator or a specific, catchable "unregistered" exception.

- [ ] T004 [US1] Create `Modules/Reports/App/Contracts/ReportGeneratorInterface.php`
- [ ] T005 [US1] Create `Modules/Reports/App/Contracts/ReportServiceInterface.php`
- [ ] T006 [US1] Create `Modules/Reports/App/Repositories/CommerceReportSnapshotRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Implement `ReportService::generateSnapshot()` and `getLatestSnapshot()` — registry lookup, specific exception for unregistered types (never a generic crash)
- [ ] T008 [US1] Feature test: generating a snapshot for a registered type succeeds; for an unregistered type throws a specific exception, in `Modules/Reports/tests/Feature/SnapshotGenerationTest.php` (depends on T004-T007)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Reference Generators

**Goal**: The two currently-real generators produce reproducible snapshot data.

- [ ] T009 [US2] Implement `Modules/Reports/App/Services/Generators/InventoryLevelsReportGenerator.php` — on-hand/reserved/low-stock/out-of-stock counts from Inventory's real tables
- [ ] T010 [US2] Implement `Modules/Reports/App/Services/Generators/CouponPerformanceReportGenerator.php` — redemption count/total discount/revenue-with-coupon from Coupon's real tables
- [ ] T011 [US2] Register both generators in `ReportServiceProvider` (or `ReportService`'s constructor)
- [ ] T012 [US2] Feature test: each generator's snapshot data matches a direct query against its source module for the same tenant/period, in `Modules/Reports/tests/Feature/SnapshotGenerationTest.php` (depends on T009-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Scheduled Snapshot Job

**Goal**: One tenant's or report type's generation failure never blocks others in the same run.

- [ ] T013 [US3] Create `Modules/Reports/App/Jobs/GenerateReportsSnapshotsJob.php` (scheduled daily 01:00) — iterates every tenant × every registered report type, catching and `report()`-logging individual failures without aborting the run
- [ ] T014 [US3] Create `Modules/Reports/App/Jobs/CleanOldReportSnapshotsJob.php` (scheduled weekly) — deletes snapshots older than 90 days, per the doc
- [ ] T015 [US3] Feature test: a deliberately-failing tenant/report-type combination doesn't prevent other combinations from generating in the same job run, in `Modules/Reports/tests/Feature/JobResilienceTest.php` (depends on T013)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Read and Export Endpoints

**Goal**: A report read always returns either real data or the stable unavailable shape; exports run on the correct queue.

- [ ] T016 [US4] Implement `ReportService::export()` — queues an export job on the `exports` queue, returns `{job_id}`; download link expires 24h after generation
- [ ] T017 [US4] Create `Modules/Reports/App/Http/Controllers/{Admin,Tenant,Vendor}/ReportController.php` (show/export/exportStatus)
- [ ] T018 [US4] Create `Modules/Reports/App/resources/{Admin,Tenant,Vendor}/Report/ReportResource.php`
- [ ] T019 [US4] Feature test: a registered type's read returns real data; an unregistered type's read returns the stable unavailable shape; export runs on the `exports` queue, in `Modules/Reports/tests/Feature/ReadExportTest.php` (depends on T016-T018)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Vendor Dual Scoping

**Goal**: A Vendor Admin's report data never crosses vendor or tenant boundaries.

- [ ] T020 [US5] Add dual-scoping (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`) to the Vendor-guard report read path
- [ ] T021 [US5] Feature test: a request for a non-`approved` vendor/tenant pair returns 404, not 403, in `Modules/Reports/tests/Feature/VendorScopingTest.php` (depends on T020)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T022 Create `Modules/Reports/config/{acl,tenant_acl,vendor_acl}.php` registering `reports.show`/`reports.export`
- [ ] T023 Register configs + bind `ReportServiceInterface` in `ReportsServiceProvider`
- [ ] T024 Wire `admin-api.php`/`tenant-api.php`/`vendor-api.php` route files

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T025 [P] Run `./vendor/bin/pint` against all new `Modules/Reports` files
- [ ] T026 Run `specs/064-reports/quickstart.md` scenarios end-to-end
- [ ] T027 Update `documentation/modules/reports.md`'s stale "Scaffolded" status banner; note the resolved MVP-generator-scope decision
- [ ] T028 Update `specs/SPEC-KIT-BACKLOG.md` row for `064-reports` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — the registry/resolution mechanism underlies everything.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US2 (the job generates snapshots via the registered generators).
- **US4 (Phase 5)**: Depends on US1/US2.
- **US5 (Phase 6)**: Depends on US4 (dual-scoping applies to the read endpoint already built).
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (registry/resolution) → US2 (the two real generators) — the core.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (scheduled job) → US4 (read/export endpoints) — validate with quickstart.md scenarios 2–3.
4. US5 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out Reports end to end.
