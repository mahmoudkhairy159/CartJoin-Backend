# Tasks: VendorAdmin Module — Compliance Audit

**Input**: Design documents from `/specs/031-vendor-admin-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md; also `specs/030-vendor-audit`'s `ResolveVendorTenantMiddleware` (T003 of that spec) must exist before this module's US1 tasks can be completed.

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Vendor-Portal Dual-Scoping (CRITICAL), US2 = Vendor Role Isolation (CRITICAL), US3 = Middleware and Delete Consistency (MEDIUM), US4 = ACL Catalog Completeness (LOW), US5 = Test Coverage & Consistency (HIGH/LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `031-vendor-admin-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/VendorAdmin/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Vendor-Portal Dual-Scoping (CRITICAL)

**Goal**: Every VendorAdmin/VendorRole vendor-portal request is scoped by both vendor and an approved tenant workspace.

**Independent Test**: A vendor-portal request with a missing/invalid/non-approved `X-Tenant-ID` is rejected before reaching any VendorAdmin data.

- [X] T003 [US1] Apply `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` (from `specs/030-vendor-audit`) to the `vendor-api` route group used by `Modules/VendorAdmin/routes/vendor-api.php`
- [X] T004 [US1] Update `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php` and `Vendor/VendorRoleController.php` to use the middleware-resolved tenant context wherever tenant-relevant scoping applies
- [X] T005 [US1] Feature test: vendor-portal request with missing/invalid/non-approved `X-Tenant-ID` returns 404; a valid, approved workspace succeeds, in `Modules/VendorAdmin/tests/Feature/VendorAdminDualScopingTest.php` (depends on T003, T004)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Vendor Role Isolation (CRITICAL)

**Goal**: `vendor_roles` gains a `vendor_id` column; role list/show/assignment scoped to the acting vendor.

**Independent Test**: A vendor cannot list, view, or assign a role belonging to another vendor; every pre-existing `VendorAdmin.role_id` resolves correctly post-migration.

- [X] T006 [US2] Write migration `add_vendor_id_to_vendor_roles_table.php`: add nullable `vendor_id` (FK → `vendors`, cascade delete) to `vendor_roles`
- [X] T007 [US2] Write the backfill step: for each `role_id` referenced by ≥1 `VendorAdmin`, duplicate the role once per distinct referencing vendor, repoint each `VendorAdmin.role_id` (depends on T006)
- [X] T008 [US2] Make `vendor_roles.vendor_id` non-nullable once backfilled; write a correct `down()` (depends on T007)
- [X] T009 [US2] Add `vendor_id` to `VendorRole`'s `$fillable` and a `vendor()` relation in `Modules/VendorAdmin/App/Models/VendorRole.php` (depends on T006)
- [X] T010 [US2] Add a `vendorId()` filter method to `Modules/VendorAdmin/App/Filters/VendorRoleFilter.php`; update `Vendor/VendorRoleController.php` to force-apply it on index/dropdown, and add an ownership check to `show()` returning 404 for a foreign vendor's role (depends on T009)
- [X] T011 [US2] Feature test: backfill correctness (every `VendorAdmin.role_id` still resolves post-migration) and role list/show/assignment cross-vendor isolation, in `Modules/VendorAdmin/tests/Feature/VendorRoleControllerTest.php` (depends on T007, T010)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Middleware and Delete Consistency (MEDIUM)

- [X] T012 [P] [US3] Fix `Modules/VendorAdmin/App/Http/Middleware/CheckPermission.php` to return HTTP 403 matching its `statusCode: 403` body; add `declare(strict_types=1);`
- [X] T013 [US3] Update `Modules/VendorAdmin/App/Services/VendorAdminService.php::deleteOne()`/whatever `destroy()` delegates to, to route through `VendorAdminRepository::deleteAccount()` (soft delete) instead of the generic hard-delete path
- [X] T014 [US3] Update `VendorAdminService::restoreVendorAdminAccount()` to also call `VendorAdminRepository::restoreAccount()`, clearing `deleted_by_user_at`
- [X] T015 [US3] Feature test: delete preserves the row with `deleted_by_user_at` set; restore clears it and reactivates `is_active`, in `Modules/VendorAdmin/tests/Feature/VendorAdminDeleteRestoreTest.php` (depends on T013, T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — ACL Catalog Completeness (LOW)

- [X] T016 [US4] Coordinate with `specs/030-vendor-audit`'s REQ-030-004: confirm whether `vendor-documents.*`/`vendor-payout-accounts.*` keys were already added to `Modules/Vendor/config/vendor_acl.php`; if not yet done, add them there (not duplicated into `Modules/VendorAdmin`), per the ownership decision in Clarifications

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Test Coverage & Consistency (HIGH/LOW)

- [X] T017 [P] [US5] Write `Modules/VendorAdmin/tests/Feature/VendorAdminControllerTest.php` covering full CRUD across both guards (401/403/422/200/201/404)

---

## Phase 7: Polish & Cross-Cutting Concerns

- [X] T018 [P] Run `./vendor/bin/pint` against all modified `Modules/VendorAdmin` files
- [X] T019 Run `specs/031-vendor-admin-audit/quickstart.md` scenarios 1–4 end-to-end
- [X] T020 Update `specs/SPEC-KIT-BACKLOG.md` row for `031-vendor-admin-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies, but T003 requires `specs/030-vendor-audit`'s middleware to exist (cross-spec dependency, tracked at implementation time).
- **US1 (Phase 2)**: Depends on `specs/030-vendor-audit`'s middleware being implemented first.
- **US2 (Phase 3)**: No dependency on US1 — can proceed in parallel with it.
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Depends on coordinating with `specs/030-vendor-audit`'s implementation status.
- **US5 (Phase 6)**: Depends on T002 and benefits from prior stories' test tasks.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (dual-scoping, cross-spec dependent) and US2 (role isolation, independent) — the two Critical fixes, US2 can start immediately while US1 waits on the shared middleware.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4/US5 — Medium/Low, can proceed in any order.
