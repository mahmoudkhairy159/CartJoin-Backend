# Tasks: Tenant Module — Compliance Audit

**Input**: Design documents from `/specs/027-tenant-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Documentation Accuracy (CRITICAL), US2 = Broken Route Fix (CRITICAL), US3 = Public Branch Tenant Scoping (HIGH), US4 = FormRequest Route Parameter Fix (HIGH), US5 = Service Interface Completeness (MEDIUM), US6 = ACL Granularity (LOW, optional), US7 = Test Coverage (MEDIUM), US8 = Code Consistency (LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `027-tenant-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Tenant/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Documentation Accuracy (CRITICAL)

**Goal**: Tenant docs describe the actual guard-based resolution mechanism, not the undeployed `stancl/tenancy` design.

- [ ] T003 [P] [US1] Rewrite the tenant-resolution sections of `documentation/modules/tenant.md` to describe `app/Traits/ResolvesTenantContext.php` and the `is_active` boolean lifecycle; remove `HasDomains`/`status` suspend-activate references
- [ ] T004 [P] [US1] Rewrite `documentation/multitenancy.md`'s tenant-resolution section to match
- [ ] T005 [P] [US1] Remove/correct the suspend/activate workflow section in `documentation/workflows/tenant-management.md` (no corresponding route exists)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Broken Route Fix (CRITICAL)

**Goal**: No route points at a nonexistent controller method.

**Independent Test**: `GET /api/tenant/v1/dealer-platform/tenants` returns 404 (undefined route), not 500.

- [ ] T006 [US2] Remove the `dealer-platform/tenants` and `dealer-platform/tenants/{id}` route definitions from `Modules/Tenant/routes/tenant-api.php:31-32`
- [ ] T007 [US2] Update `documentation/modules/tenant.md:375-376` to remove the now-nonexistent endpoint documentation
- [ ] T008 [US2] Feature test: requesting the removed routes returns 404, in `Modules/Tenant/tests/Feature/TenantBranchControllerTest.php` (depends on T006)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Public Branch Tenant Scoping (HIGH)

**Goal**: Public branch browsing requires and enforces a tenant identifier; cross-tenant access 404s.

**Independent Test**: List without `tenant_id` → 422; list with `tenant_id` → only that tenant's branches; show a branch belonging to a different tenant than specified → 404.

- [ ] T009 [US3] Add a required, validated `tenant_id` (or `code`) query parameter to the public branch index/show FormRequest(s) under `Modules/Tenant/App/Http/Requests/User/TenantBranch/`
- [ ] T010 [US3] Update `Modules/Tenant/App/Http/Controllers/User/TenantBranchController.php:90-93,98-114` to filter `index()` and validate `show()` ownership using `TenantBranchRepository::getByTenantId`/`findOneByTenantId` (already correctly implemented in the Repository per the audit) instead of the unscoped `findOneById`
- [ ] T011 [US3] Feature test: public list without `tenant_id` returns 422; with a valid `tenant_id` returns only that tenant's branches; `show()` for a cross-tenant branch ID returns 404, in `Modules/Tenant/tests/Feature/TenantBranchControllerTest.php` (depends on T009, T010)

**Checkpoint**: US3 complete — the confirmed cross-tenant leak is closed.

---

## Phase 5: US4 — FormRequest Route Parameter Fix (HIGH)

**Goal**: Branch updates succeed without throwing.

**Independent Test**: Updating an existing branch (admin or tenant guard) succeeds; uniqueness validation correctly excludes the branch being updated.

- [ ] T012 [P] [US4] Fix `Modules/Tenant/App/Http/Requests/Admin/TenantBranch/UpdateTenantBranchRequest.php:21,23` to use `$this->route('id')` instead of `request('id')`
- [ ] T013 [P] [US4] Fix the identical bug in `Modules/Tenant/App/Http/Requests/Tenant/TenantBranch/UpdateTenantBranchRequest.php:21,23`
- [ ] T014 [US4] Feature test: updating a branch on both admin and tenant guards succeeds without exception; a tenant admin updating a different tenant's branch returns 404, in `Modules/Tenant/tests/Feature/TenantBranchControllerTest.php` (depends on T012, T013)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Service Interface Completeness (MEDIUM)

**Goal**: Interfaces declare every method their Controller calls.

- [ ] T015 [P] [US5] Add `import`, `export`, `validateImport` to `Modules/Tenant/App/Contracts/TenantServiceInterface.php`
- [ ] T016 [P] [US5] Add the same to `Modules/Tenant/App/Contracts/TenantBranchServiceInterface.php`

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — ACL Granularity (LOW, optional)

**Goal**: Branch admin endpoints use their own permission keys.

- [ ] T017 [US6] Add a `tenant-branches` permission group to `Modules/Tenant/config/acl.php`; update `Admin/TenantBranchController.php:40-45` middleware to reference the new keys
- [ ] T018 [US6] Write a seeder/migration step granting the new `tenant-branches.*` keys to any role currently holding `tenants.*`, to avoid an access regression

**Checkpoint**: US6 complete (optional — can be deferred).

---

## Phase 8: US7 — Test Coverage (MEDIUM)

**Goal**: Baseline coverage for Tenant/Branch CRUD across all three guards.

- [ ] T019 [P] [US7] Write `Modules/Tenant/tests/Feature/TenantControllerTest.php` covering admin CRUD + tenant self-service profile/working-hours/owners update (401/403/422/200/201/404)
- [ ] T020 [US7] Consolidate `Modules/Tenant/tests/Feature/TenantBranchControllerTest.php` (started in T008/T011/T014) to also cover admin/tenant branch CRUD success/failure cases

**Checkpoint**: US7 complete.

---

## Phase 9: US8 — Code Consistency (LOW)

- [ ] T021 [P] [US8] Add `declare(strict_types=1);` to `Modules/Tenant/App/Models/{Tenant,TenantBranch,BranchVendorAccess}.php`, `Repositories/TenantRepository.php`, `Services/TenantService.php`, `Contracts/TenantServiceInterface.php`

---

## Phase 10: Polish & Cross-Cutting Concerns

- [ ] T022 [P] Run `./vendor/bin/pint` against all modified `Modules/Tenant` files
- [ ] T023 Run `specs/027-tenant-audit/quickstart.md` scenarios 1–6 end-to-end
- [ ] T024 Update `specs/SPEC-KIT-BACKLOG.md` row for `027-tenant-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Independent — doc-only.
- **US2 (Phase 3)**: Independent.
- **US3 (Phase 4)**: Independent — the Critical/High security fix, should land early.
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Independent, optional/deferrable.
- **US7 (Phase 8)**: Depends on T002 and benefits from US2/US3/US4's test tasks being written first.
- **US8 (Phase 9)**: Independent.
- **Polish (Phase 10)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (doc correction) → US2 (dead route removal) → US3 (tenant-scoping leak) → US4 (broken FormRequest) — the four Critical/High fixes.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–4.
3. US5/US6/US7/US8 — Medium/Low, can proceed in any order.
