# Tasks: Core Module — Compliance Audit

**Input**: Design documents from `/specs/022-core-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII requires feature-test coverage through guard + permission middleware.

**Organization**: Tasks are grouped by requirement group from spec.md (this is an audit spec, so "user stories" map to the 6 requirement groups, ordered by audit severity: HIGH → MEDIUM → LOW).

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: US1 = Service Layer Compliance (HIGH), US2 = Authorization Gaps (HIGH), US3 = Transaction Discipline (MEDIUM), US4 = Repository Consistency (MEDIUM), US5 = Enum Compliance (LOW), US6 = Route Gap (LOW)

## Phase 1: Setup

- [X] T001 Confirm current branch is `022-core-audit` and working tree is clean before starting (`git status`)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: New interfaces must exist before any controller/provider rewiring in later phases.

- [X] T002 [P] Create `Modules/Core/App/Contracts/CoreConfigServiceInterface.php` (methods: `getConfigs()`, `updateConfigs(array $data)`, matching `CoreConfigRepository`'s current public surface)
- [X] T003 [P] Create `Modules/Core/App/Contracts/PresignedUploadServiceInterface.php` (methods: `generateSingle(array $data)`, `generateBatch(array $data)`, matching `PresignedUploadService`'s current public surface)
- [X] T004 [P] Create `Modules/Core/App/Contracts/WorkingHoursServiceInterface.php` if it does not already exist (mirror `WorkingHoursService`'s current public methods)

**Checkpoint**: Interfaces exist — US1/US2/US3 work can begin.

---

## Phase 3: US1 — Service Layer Compliance (HIGH severity)

**Goal**: `CoreConfigController`, `PresignedUploadController`, and `WorkingHoursService` consumers resolve their dependency via an interface, not a concrete Repository/Service class.

**Independent Test**: Each of the 3 `CoreConfigController` classes (Admin/Tenant/User) has zero references to `CoreConfigRepository`; `CoreServiceProvider` binds all 3 interfaces from Phase 2.

- [X] T005 [US1] Create `Modules/Core/App/Services/CoreConfigService.php` implementing `CoreConfigServiceInterface`, injecting `CoreConfigRepository` (depends on T002)
- [X] T006 [US1] Bind `CoreConfigServiceInterface => CoreConfigService`, `PresignedUploadServiceInterface => PresignedUploadService`, `WorkingHoursServiceInterface => WorkingHoursService` in `Modules/Core/App/Providers/CoreServiceProvider.php::register()` (depends on T002, T003, T004, T005)
- [X] T007 [P] [US1] Update `Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php` to inject `CoreConfigServiceInterface` instead of `CoreConfigRepository` (depends on T006)
- [X] T008 [P] [US1] Update `Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php` to inject `CoreConfigServiceInterface` instead of `CoreConfigRepository` (depends on T006)
- [X] T009 [P] [US1] Update `Modules/Core/App/Http/Controllers/User/CoreConfigController.php` to inject `CoreConfigServiceInterface` instead of `CoreConfigRepository` (depends on T006)
- [X] T010 [P] [US1] Update the 3 `PresignedUploadController` classes (Admin/Tenant/User) to type-hint `PresignedUploadServiceInterface` instead of the concrete `PresignedUploadService` (depends on T006)
- [X] T011 [US1] Feature test: config read/update still returns identical response shape through the new Service on all 3 surfaces, in `Modules/Core/tests/Feature/CoreConfigServiceComplianceTest.php` (depends on T007, T008, T009)

**Checkpoint**: US1 complete — Core's controllers no longer bypass the Service layer.

---

## Phase 4: US2 — Authorization Gaps (HIGH severity)

**Goal**: Presigned-upload endpoints are permission-gated on admin/tenant and require auth on user-api (guest bypass removed).

**Independent Test**: Unauthorized admin/tenant callers get 403; unauthenticated user-api callers get 401; granted callers get unchanged 200 payloads.

- [X] T012 [P] [US2] Add `uploads.generate` permission entry to `Modules/Core/config/acl.php`
- [X] T013 [P] [US2] Add `uploads.generate` permission entry to `Modules/Core/config/tenant_acl.php`
- [X] T014 [US2] Add `permission:uploads.generate` middleware to the `presigned-upload.generate` route in `Modules/Core/routes/admin-api.php` (depends on T012)
- [X] T015 [US2] Add `tenantPermission:uploads.generate` middleware to the `presigned-upload.generate` route in `Modules/Core/routes/tenant-api.php` (depends on T013)
- [X] T016 [US2] Remove the guest-allowed bypass on the `presigned-upload.generate` route in `Modules/Core/routes/user-api.php`, requiring `auth:user-api` unconditionally
- [X] T017 [US2] Feature test: 403 without `uploads.generate` grant, 200 with it (admin + tenant), 401 unauthenticated on user-api, in `Modules/Core/tests/Feature/PresignedUploadAuthorizationTest.php` (depends on T014, T015, T016)

**Checkpoint**: US2 complete — every presigned-upload route enforces guard + permission per Constitution Principle IV.

---

## Phase 5: US3 — Transaction Discipline (MEDIUM severity)

**Goal**: `PresignedUploadService` write paths run inside `DB::transaction()`.

**Independent Test**: `generateSingle()`/`generateBatch()` return identical payloads; wrapping is visible in a code review diff.

- [X] T018 [US3] Wrap `PresignedUploadService::generateSingle()` body in `DB::transaction()` in `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php`
- [X] T019 [US3] Wrap `PresignedUploadService::generateBatch()` body in `DB::transaction()` in the same file (depends on T018 for shared review context, not code dependency — can run in parallel in practice)

**Checkpoint**: US3 complete.

---

## Phase 6: US4 — Repository Consistency (MEDIUM severity)

**Goal**: `CoreConfigRepository` extends `CustomBaseRepository` like every other Core repository.

**Independent Test**: `getConfigs()`/`updateConfigs()` behavior is byte-identical to before the change (existing feature tests, if any, plus T011 above, must still pass).

- [X] T020 [US4] Change `Modules/Core/App/Repositories/CoreConfigRepository.php` to extend `CustomBaseRepository` instead of the raw Prettus `BaseRepository`; verify `model()` and any overridden methods remain compatible

**Checkpoint**: US4 complete.

---

## Phase 7: US5 — Enum Compliance (LOW severity)

**Goal**: `WeekDay` gains the standard backed-enum helper set.

**Independent Test**: New static methods return correct values; existing `label()`, `options()`, `fromCarbonDayOfWeek()` behavior is unchanged.

- [X] T021 [US5] Add `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()` static methods to `Modules/Core/App/Enums/WeekDay.php`, matching the helper signatures used in `Modules/Pricing`'s enums

**Checkpoint**: US5 complete.

---

## Phase 8: US6 — Route Gap (LOW severity)

**Goal**: Admin Colors surface gets parity with Tags (a `show` route).

**Independent Test**: `GET /api/admin/v1/colors/{id}` returns a `ColorResource` payload.

- [X] T022 [US6] Add `GET /colors/{id}` route (`admin-api.colors.show`, `auth:admin-api` + `permission:colors.show`) to `Modules/Core/routes/admin-api.php`
- [X] T023 [US6] Confirm `ColorController::show()` exists on the Admin controller (add if missing) and returns `ColorResource` (depends on T022)

**Checkpoint**: US6 complete — all 6 requirement groups closed.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [X] T024 [P] Run `./vendor/bin/pint` against all modified `Modules/Core` files
- [X] T025 Run `specs/022-core-audit/quickstart.md` scenarios 1–6 end-to-end — verified via route-collector (middleware on all 3 surfaces), config inspector (`uploads.generate` registered), container binding resolution (all 3 interfaces), and `WeekDayEnumTest` (helpers + unchanged custom methods). HTTP-scenario 2/3 grant-asserts require the repo-wide `RefreshDatabase` migration-ordering fix (see `/speckit.implement` completion notes) to run as PHPUnit; the middleware they exercise is confirmed wired.
- [X] T026 Update `documentation/modules/core.md` to reflect the new `uploads.generate` permission and the Colors show route (no longer an undocumented gap)
- [ ] T027 Update `specs/SPEC-KIT-BACKLOG.md` row for `022-core-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies.
- **Foundational (Phase 2)**: Depends on Setup — BLOCKS US1/US2/US3 (all need the new interfaces).
- **US1–US6 (Phases 3–8)**: US1 and US2 are HIGH priority and should land first; US3/US4 are independent of US1/US2 and can run in parallel; US5/US6 have no dependency on any other story and can run any time after Setup.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

### Parallel Opportunities

- T002, T003, T004 (Foundational interfaces) run in parallel.
- T007, T008, T009, T010 (controller updates across 3 surfaces) run in parallel once T006 lands.
- T012, T013 (ACL config on two files) run in parallel.
- US3, US4, US5, US6 have no cross-dependencies and can be staffed in parallel with US1/US2.

## Implementation Strategy

### MVP First

1. Complete Phase 1 (Setup) + Phase 2 (Foundational).
2. Complete Phase 3 (US1) and Phase 4 (US2) — these are the two HIGH-severity gaps (Principle II and Principle IV violations) and constitute the compliance MVP.
3. **STOP and VALIDATE** using quickstart.md scenarios 1–3.
4. Then proceed through US3 → US4 → US5 → US6 → Polish.

### Incremental Delivery

Each phase (US1 through US6) is independently testable and does not block the others except through the shared Foundational phase — a reviewer can approve/merge them as separate commits in the order listed.
