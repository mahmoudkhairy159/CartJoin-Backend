# Tasks: Faqs Module — Compliance Audit

**Input**: Design documents from `/specs/039-faqs-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage); this module carries a Critical Principle I fix.

**Organization**: US1 = Cross-Tenant Category Rejection (CRITICAL), US2 = Schema Drift Resolution (HIGH), US3 = Vendor Authorization Layer (HIGH), US4 = Error Handling Correction (LOW), US5 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `039-faqs-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Faqs/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Cross-Tenant Category Rejection (CRITICAL)

**Goal**: A Tenant Admin cannot attach a FAQ to another tenant's category.

- [X] T003 [US1] Update `Tenant/Faq/StoreFaqRequest.php` — add `->where('tenant_id', $tenantId)` to the `faq_category_id` exists rule
- [X] T004 [P] [US1] Update `Tenant/Faq/UpdateFaqRequest.php` the same way
- [X] T005 [US1] Feature test: cross-tenant `faq_category_id` rejected with 422, in `Modules/Faqs/tests/Feature/FaqTenantScopingTest.php` (depends on T003-T004)

**Checkpoint**: US1 complete — the Critical Principle I gap is closed.

---

## Phase 3: US2 — Schema Drift Resolution (HIGH)

- [X] T006 [US2] Write migration `add_updated_by_to_faqs_and_faq_categories_tables.php`: adds nullable `updated_by_id`/`updated_by_type` to both tables, with a correct `down()`
- [X] T007 [US2] Verify `Faq`/`FaqCategory` `$fillable` and any observer correctly stamp the new columns (depends on T006)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Vendor Authorization Layer (HIGH)

- [X] T008 [US3] Create `Modules/Faqs/config/vendor_acl.php` registering `faqs.show`, `faq-categories.show`
- [X] T009 [US3] Register the config in `FaqsServiceProvider::registerConfig()` (depends on T008)
- [X] T010 [P] [US3] Add `vendorPermission:faqs.show` middleware to `Vendor/FaqController.php` routes
- [X] T011 [P] [US3] Add `vendorPermission:faq-categories.show` middleware to `Vendor/FaqCategoryController.php` routes
- [X] T012 [US3] Feature test: vendor without permission gets 403, with permission gets 200, in `Modules/Faqs/tests/Feature/FaqVendorPermissionTest.php` (depends on T008-T011)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Error Handling Correction (LOW)

- [X] T013 [US4] Replace generic `catch (\Exception $e)` in `Vendor/FaqController::index()/show()` with explicit not-found (404) detection and logged 500 for other exceptions
- [X] T014 [P] [US4] Same fix in `Vendor/FaqCategoryController.php` if it has the same pattern

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Test Coverage (MEDIUM)

- [X] T015 [P] [US5] Write `Modules/Faqs/tests/Feature/FaqControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [X] T016 Consolidate reorder and read-only Vendor/User scoping coverage (builds on T005, T012)

**Checkpoint**: US5 complete.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [X] T017 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Faqs` files
- [X] T018 Run `specs/039-faqs-audit/quickstart.md` scenarios 1–5 end-to-end
- [X] T019 Update `specs/SPEC-KIT-BACKLOG.md` row for `039-faqs-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — the Critical fix, must land first.
- **US2 (Phase 3)**: Independent.
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Depends on T002 and benefits from US1/US3's test tasks being written first.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (cross-tenant category rejection) — the Critical Principle I fix.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2/US3/US4/US5 — High/Low/Medium, can proceed in any order once US1 is verified.
