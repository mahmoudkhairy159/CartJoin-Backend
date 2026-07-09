# Tasks: Category Module — Compliance Audit

**Input**: Design documents from `/specs/033-category-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Repository-Level Tenant Scoping (HIGH), US2 = Cross-Tenant Parent Assignment (HIGH), US3 = Nesting Depth Enforcement (MEDIUM), US4 = Resource Consolidation (MEDIUM), US5 = Dead Code Cleanup (LOW), US6 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `033-category-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Category/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Repository-Level Tenant Scoping (HIGH)

**Goal**: Single-record category reads/toggle are tenant-scoped at the repository layer, not per-controller.

**Independent Test**: A Tenant/Vendor/User request for another tenant's category returns 404 via the repository method itself.

- [ ] T003 [US1] Add `CategoryRepository::findOneByIdForTenant(int $id, int $tenantId)` in `Modules/Category/App/Repositories/CategoryRepository.php`
- [ ] T004 [US1] Update `CategoryRepository::toggleIsActive()` to accept and apply a tenant scope when invoked from a scoped-guard context
- [ ] T005 [P] [US1] Update `Modules/Category/App/Http/Controllers/Tenant/CategoryController.php` to use `findOneByIdForTenant()` instead of its manual check
- [ ] T006 [P] [US1] Update `Modules/Category/App/Http/Controllers/Vendor/CategoryController.php` the same way
- [ ] T007 [P] [US1] Update `Modules/Category/App/Http/Controllers/User/CategoryController.php` the same way
- [ ] T008 [US1] Feature test: cross-tenant category read/toggle returns 404 across Tenant/Vendor/User surfaces, in `Modules/Category/tests/Feature/CategoryTenantScopingTest.php` (depends on T003-T007)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Cross-Tenant Parent Assignment (HIGH)

**Goal**: Admin cannot cross-link a category's `parent_id` to a different tenant.

- [ ] T009 [US2] Update `Modules/Category/App/Http/Requests/Admin/Category/StoreCategoryRequest.php` — add `->where('tenant_id', $tenantId)` to the `parent_id` exists rule
- [ ] T010 [P] [US2] Update `Modules/Category/App/Http/Requests/Admin/Category/UpdateCategoryRequest.php` the same way
- [ ] T011 [US2] Feature test: admin create/update with cross-tenant `parent_id` returns 422, in `Modules/Category/tests/Feature/CategoryControllerTest.php` (depends on T009-T010)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Nesting Depth Enforcement (MEDIUM)

- [ ] T012 [US3] Add a depth-check helper to `Modules/Category/App/Services/CategoryService.php` computing `new_parent_depth + subtree_max_depth` (reusing `childrenRecursive()`)
- [ ] T013 [US3] Wire the depth check into `createOne()`/`updateOne()`, rejecting with a validation error if the result exceeds 5
- [ ] T014 [US3] Feature test: 6th-level category creation rejected, 5th-level accepted, and a subtree-move exceeding the limit rejected, in `Modules/Category/tests/Feature/CategoryTreeTest.php` (depends on T012-T013)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Resource Consolidation (MEDIUM)

- [ ] T015 [US4] Create `Modules/Category/App/resources/BaseCategoryResource.php` with shared fields (id, tenant_id, parent, image/icon URLs, translations, sort_order, is_active)
- [ ] T016 [P] [US4] Refactor `Admin/Category/CategoryResource.php` to extend/compose `BaseCategoryResource`
- [ ] T017 [P] [US4] Refactor `Tenant/Category/CategoryResource.php` the same way
- [ ] T018 [P] [US4] Refactor `Vendor/Category/CategoryResource.php` the same way
- [ ] T019 [P] [US4] Refactor `User/Category/CategoryResource.php` the same way
- [ ] T020 Snapshot test confirming all four surfaces' JSON output is unchanged after refactor (depends on T015-T019)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Dead Code Cleanup (LOW)

- [ ] T021 [US5] Fix `CategoryRepository::listForDropdown()` to eager-load `translations`
- [ ] T022 [US5] Wire Admin and Tenant `list-dropdown` actions to call the fixed `listForDropdown()` instead of `getAll()` (depends on T021)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Test Coverage (MEDIUM)

- [ ] T023 [P] [US6] Write `Modules/Category/tests/Feature/CategoryControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [ ] T024 [P] [US6] Write `Modules/Category/tests/Feature/CategoryTreeTest.php` covering tree endpoint across all four surfaces (builds on T014)
- [ ] T025 Consolidate toggle-is-active and read-only Vendor/User scoping coverage (builds on T008)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T026 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Category` files
- [ ] T027 Run `specs/033-category-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T028 Update `specs/SPEC-KIT-BACKLOG.md` row for `033-category-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories.
- **US2 (Phase 3)**: Independent of US1.
- **US3 (Phase 4)**: Independent, but shares `CategoryService` with US1's controller changes — sequence after US1 to avoid merge friction.
- **US4 (Phase 5)**: Independent; purely presentation-layer.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Depends on T002 and benefits from US1–US3's test tasks being written first.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (repository-level tenant scoping) + US2 (cross-tenant parent rejection) — the two High-severity fixes.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4/US5/US6 — Medium/Low, can proceed in any order once US1/US2 are verified.
