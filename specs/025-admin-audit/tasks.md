# Tasks: Admin Module — Compliance Audit

**Input**: Design documents from `/specs/025-admin-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this audit establishes the baseline).

**Organization**: US1 = Response Envelope Correctness (HIGH), US2 = Queue Naming (HIGH), US3 = Test Coverage (HIGH), US4 = Import Password Handling (MEDIUM), US5 = Code Consistency (MEDIUM — strict_types, route-param read, Controller business-logic leak).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `025-admin-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Admin/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Response Envelope Correctness (HIGH)

**Goal**: Permission-denied responses return HTTP 403 with a matching `statusCode: 403` body.

**Independent Test**: Call any permission-guarded endpoint as an admin lacking that permission — HTTP status and body `statusCode` both read 403.

- [X] T003 [US1] Fix `Modules/Admin/App/Http/Middleware/CheckPermission.php:20-25` — change the `HttpResponseException` response to use HTTP status 403 (matching the body's existing `statusCode: 403`)
- [X] T004 [US1] Feature test: authenticated admin without the required permission receives HTTP 403 with body `statusCode: 403`, in `Modules/Admin/tests/Feature/CheckPermissionTest.php` (depends on T003)
- [X] T005 [US1] Feature test: unauthenticated request still receives HTTP 401 (regression guard — confirms `auth:admin-api` behavior untouched), same file (depends on T003)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Queue Naming Convention (HIGH)

**Goal**: `ImportAdminsJob` runs on the `imports` named queue.

**Independent Test**: Triggering an import dispatches the job onto `imports`, not `default`.

- [X] T006 [US2] Add `->onQueue('imports')` to the `ImportAdminsJob::dispatch(...)` call in `Modules/Admin/App/Services/AdminService.php:93`
- [X] T007 [US2] Feature test: `Queue::fake()` assertion that `ImportAdminsJob` is pushed onto the `imports` queue when `AdminService::import()` is called, in `Modules/Admin/tests/Feature/AdminImportTest.php` (depends on T006)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Test Coverage Baseline (HIGH)

**Goal**: `Modules/Admin/tests/Feature` exists and covers 401/403/422/200/201/404 for both `Admin` and `Role` entities.

**Independent Test**: `php artisan test Modules/Admin` runs and passes.

- [X] T008 [P] [US3] Write `Modules/Admin/tests/Feature/AdminControllerTest.php` covering: unauthenticated (401), unauthorized (403 — reuses US1 fix), validation failure (422) on store/update, successful create/update/list/show (200/201), destroy on nonexistent ID (404)
- [X] T009 [P] [US3] Write `Modules/Admin/tests/Feature/RoleControllerTest.php` covering the same six cases for Role, plus the super-admin delete-protection case (depends on US5's T013 for the relocated guard, but can be written against current behavior first and adjusted)

**Checkpoint**: US3 complete — baseline coverage established.

---

## Phase 5: US4 — Import Password Handling (MEDIUM)

**Goal**: Password-less import rows receive a random password, never the hardcoded literal.

**Independent Test**: Two password-less rows in the same import batch receive different, non-predictable passwords.

- [X] T010 [US4] Replace the hardcoded `'Password1!'` fallback in `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:275` with `Str::password()`
- [X] T011 [US4] Feature test: import a CSV with a password-less row twice (two separate rows in one batch); assert both resulting admins have non-empty, non-equal, non-`'Password1!'` password hashes, in `Modules/Admin/tests/Feature/AdminImportTest.php` (same file as T007; depends on T010)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Code Consistency (MEDIUM)

**Goal**: strict_types everywhere, `$this->route('id')` consistency, Controller business-logic leak closed.

**Independent Test**: No file lacks `strict_types`; `UpdateAdminRequest` behavior unchanged; super-admin delete rejection unchanged, now via Service.

- [X] T012 [P] [US5] Add `declare(strict_types=1);` to the 15 files identified in the audit: `Modules/Admin/App/Filters/{AdminsFilter,RolesFilter}.php`, `Modules/Admin/App/Http/Middleware/CheckPermission.php`, `Modules/Admin/App/Models/{Admin,Role,RoleTranslation}.php`, `Modules/Admin/App/Providers/{AdminServiceProvider,EventServiceProvider,RouteServiceProvider}.php`, `Modules/Admin/App/resources/Admin/{AdminCollection,AdminResource,BaseAdminResource}.php`, `Modules/Admin/App/resources/Role/{BaseRoleResource,RoleCollection,RoleResource}.php`
- [X] T013 [US5] Add a `SUPER_ADMIN_ID` constant to `Modules/Admin/App/Models/Role.php`; add a `deleteOne()` override in `Modules/Admin/App/Services/RoleService.php` that rejects deletion when `$id === Role::SUPER_ADMIN_ID` with the same existing message/status; remove the inline `if ($id == 1)` check from `Modules/Admin/App/Http/Controllers/RoleController.php:196-204`
- [X] T014 [US5] Replace `request()->id` with `$this->route('id')` at `Modules/Admin/App/Http/Requests/Admin/UpdateAdminRequest.php:21,26`
- [X] T015 [US5] Feature test: attempting to delete the super-admin role still returns the pre-existing rejection message/status, now sourced from `RoleService` instead of the Controller, in `Modules/Admin/tests/Feature/RoleControllerTest.php` (same file as T009; depends on T013)

**Checkpoint**: US5 complete.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [X] T016 [P] Run `./vendor/bin/pint` against all modified `Modules/Admin` files
- [ ] T017 Run `specs/025-admin-audit/quickstart.md` scenarios 1–4 end-to-end
- [X] T018 Correct `documentation/modules/admin.md:187-200`'s stale `RoleService::actingAdminId()` reference to describe the actual `TracksUserActionsTrait`-based mechanism
- [ ] T019 Update `specs/SPEC-KIT-BACKLOG.md` row for `025-admin-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies; T002 (phpunit.xml registration) must land before any Phase 2+ test task can actually run via `php artisan test`.
- **US1 (Phase 2)**: No dependency on other stories.
- **US2 (Phase 3)**: Independent of US1.
- **US3 (Phase 4)**: Depends on T002; RoleControllerTest's super-admin case (T009) is easiest to finalize after US5's T013 lands, but can be scaffolded earlier.
- **US4 (Phase 5)**: Independent of US1/US2/US3.
- **US5 (Phase 6)**: Independent of US1–US4, except T015 depends on T013.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (envelope fix) → US2 (queue fix) — the three HIGH-severity, zero-risk mechanical fixes.
2. US3 (test coverage) — establishes the safety net before further changes.
3. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
4. US4 and US5 (MEDIUM) — can proceed in either order or in parallel, both independent of US1–US3.
