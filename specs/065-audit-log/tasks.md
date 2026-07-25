# Tasks: AuditLog Module — Implementation

**Input**: Design documents from `/specs/065-audit-log/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Recording Mechanism, US2 = Auditable Trait, US3 = Immutable Read-Only Access, US4 = Tenant-Scoped Query Access, US5 = Retention and Purge.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `065-audit-log` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/AuditLog/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/AuditLog/App/Enums/AuditLogEvent.php` — backed enum, 5 values, standard helper set
- [ ] T004 Add enum cast to `AuditLog` model
- [ ] T005 Remove `Modules/AuditLog/App/Http/Controllers/User/AuditLogController.php` and empty `Modules/AuditLog/routes/user-api.php` (no User surface per doc's Guards header)

---

## Phase 2: US1 — Recording Mechanism

**Goal**: `record()` never blocks the caller and never stores redacted fields.

- [ ] T006 [US1] Create `Modules/AuditLog/App/Contracts/AuditLogServiceInterface.php`
- [ ] T007 [US1] Create `Modules/AuditLog/App/Repositories/AuditLogRepository.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Create `Modules/AuditLog/App/Jobs/RecordAuditLogJob.php` — captures actor/tenant/IP/user-agent/URL at dispatch time, applies the redaction denylist, writes the `AuditLog` row
- [ ] T009 [US1] Implement `AuditLogService::record()` — dispatches `RecordAuditLogJob`, returns immediately
- [ ] T010 [US1] Add `auditlog.redacted_fields` (e.g. `['password', 'token', 'secret']`) to `Modules/AuditLog/config/config.php`
- [ ] T011 [US1] Feature test: `record()` queues the job without inline execution; a redacted field never appears in the stored row, in `Modules/AuditLog/tests/Feature/RecordingTest.php` (depends on T006-T010)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Auditable Trait

**Goal**: A reusable trait exists for any future consumer to adopt.

- [ ] T012 [US2] Create `Modules/AuditLog/App/Traits/Auditable.php` — hooks `created`/`updated`/`deleted`/`restored`, calls `record()`
- [ ] T013 [US2] Feature test: a throwaway test model using the trait produces correct `AuditLog` rows for each lifecycle event; confirm zero existing module files are modified to adopt it, in `Modules/AuditLog/tests/Feature/AuditableTraitTest.php` (depends on T012)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Immutable Read-Only Access

**Goal**: No write endpoint can ever exist for `AuditLog`.

- [ ] T014 [US3] Create `Modules/AuditLog/App/Http/Controllers/{Admin,Tenant}/AuditLogController.php` — `index`/`show`/`export` only
- [ ] T015 [US3] Feature test: confirm no route exists for `store`/`update`/`destroy` on either surface, in `Modules/AuditLog/tests/Feature/ImmutableAccessTest.php` (depends on T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Tenant-Scoped Query Access

**Goal**: A Tenant Admin never sees another tenant's or platform-wide rows.

- [ ] T016 [US4] Force-scope `Tenant\AuditLogController::indexFilters()` to the authenticated Tenant Admin's own resolved `tenant_id`
- [ ] T017 [US4] Feature test: a Tenant Admin's query never returns another tenant's or a `NULL`-tenant (platform-wide) row, in `Modules/AuditLog/tests/Feature/TenantScopingTest.php` (depends on T016)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Retention and Purge

**Goal**: Old rows are archived and removed on schedule without touching recent ones.

- [ ] T018 [US5] Add `auditlog.retention_years` (default `2`) to `Modules/AuditLog/config/config.php`
- [ ] T019 [US5] Create `Modules/AuditLog/App/Jobs/PurgeAuditLogsJob.php` (scheduled monthly) — archives rows older than the retention window to the app's default filesystem disk, then deletes them
- [ ] T020 [US5] Feature test: rows older than the retention window are archived+removed; recent rows are untouched, in `Modules/AuditLog/tests/Feature/PurgeJobTest.php` (depends on T018-T019)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T021 Create `Modules/AuditLog/config/{acl,tenant_acl}.php` registering `audit_logs.view`/`audit_logs.export`
- [ ] T022 Register configs + bind `AuditLogServiceInterface` in `AuditLogServiceProvider`
- [ ] T023 Create `Modules/AuditLog/App/resources/{Admin,Tenant}/AuditLog/*Resource*.php`
- [ ] T024 Wire `admin-api.php`/`tenant-api.php` route files
- [ ] T025 Feature test: guard + permission matrix across both surfaces, in `Modules/AuditLog/tests/Feature/AuditLogControllerTest.php` (depends on T021-T024)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T026 [P] Run `./vendor/bin/pint` against all new `Modules/AuditLog` files
- [ ] T027 Run `specs/065-audit-log/quickstart.md` scenarios end-to-end
- [ ] T028 Update `documentation/modules/audit-log.md`'s stale "Scaffolded" status banner; note that the 9 listed consumer modules are not yet retrofitted (flagged as future work)
- [ ] T029 Update `specs/SPEC-KIT-BACKLOG.md` row for `065-audit-log` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — the recording mechanism underlies everything.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Independent of US1/US2 (read surface only).
- **US4 (Phase 5)**: Depends on US3.
- **US5 (Phase 6)**: Independent, can run in parallel.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (recording mechanism) → US2 (reusable trait) — the core.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (immutable read access) → US4 (tenant scoping) — validate with quickstart.md scenarios 2–3.
4. US5 (retention/purge) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out AuditLog end to end.
