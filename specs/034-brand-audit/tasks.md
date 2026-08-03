# Tasks: Brand Module — Compliance Audit

**Input**: Design documents from `/specs/034-brand-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this module carries a NON-NEGOTIABLE Principle IV fix).

**Organization**: US1 = Vendor Tenant Resolution (CRITICAL), US2 = Per-Tenant Slug Uniqueness (HIGH), US3 = Resource Consolidation (LOW), US4 = Error Handling (LOW), US5 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `034-brand-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Brand/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Vendor Tenant Resolution (CRITICAL)

**Goal**: Vendor Brand endpoints resolve tenant scope from a validated `X-Tenant-ID` + approved `tenant_vendors` relationship instead of a nonexistent attribute.

**Independent Test**: A vendor approved for Tenant A sees Tenant A's brands with `X-Tenant-ID: A`; any other/missing header returns 404.

- [ ] T003 [US1] Create `Modules/Brand/App/Http/Middleware/ResolveVendorTenantMiddleware.php` (mirrors `030-vendor-audit`'s design): reads `X-Tenant-ID`, validates an `approved` `tenant_vendors` row for `(auth.vendor_id, tenant_id)`, 404s if absent/invalid, merges resolved `tenant_id` into the request
- [ ] T004 [US1] Register the middleware on the Vendor Brand route group in `Modules/Brand/App/Providers/BrandServiceProvider.php` / `RouteServiceProvider`
- [ ] T005 [US1] Update `Modules/Brand/App/Http/Controllers/Vendor/BrandController.php` to read the middleware-resolved `tenant_id` instead of `Auth::guard('vendor-api')->user()?->tenant_id`
- [ ] T006 [US1] Feature test: dual-scoping — approved workspace returns correct brands, non-approved/wrong/missing `X-Tenant-ID` returns 404, in `Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php` (depends on T003-T005)

**Checkpoint**: US1 complete — the NON-NEGOTIABLE Principle IV gap is closed.

---

## Phase 3: US2 — Per-Tenant Slug Uniqueness (HIGH)

- [ ] T007 [US2] Add a custom slug-uniqueness validation rule to `Modules/Brand/App/Http/Requests/Admin/Brand/StoreBrandRequest.php` (query `brands` joined to `brand_translations` for `tenant_id`+`locale`+`slug`)
- [ ] T008 [P] [US2] Apply the same rule to `Admin/Brand/UpdateBrandRequest.php`, `Tenant/Brand/StoreBrandRequest.php`, `Tenant/Brand/UpdateBrandRequest.php`
- [ ] T009 [US2] Feature test: duplicate slug within the same tenant+locale rejected (422); same slug across different tenants allowed, in `Modules/Brand/tests/Feature/BrandSlugUniquenessTest.php` (depends on T007-T008)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Resource Consolidation (LOW)

- [ ] T010 [US3] Create `Modules/Brand/App/resources/BaseBrandResource.php` with shared fields (id, tenant_id, image/logo URL, website_url, translations, sort_order, is_active)
- [ ] T011 [P] [US3] Refactor `Admin/Brand/BrandResource.php` to extend/compose `BaseBrandResource`
- [ ] T012 [P] [US3] Refactor `Tenant/Brand/BrandResource.php` the same way
- [ ] T013 [P] [US3] Refactor `Vendor/Brand/BrandResource.php` the same way
- [ ] T014 [P] [US3] Refactor `User/Brand/BrandResource.php` the same way
- [ ] T015 Snapshot test confirming all four surfaces' JSON output is unchanged after refactor (depends on T010-T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Error Handling (LOW)

- [ ] T016 [US4] Update `Vendor/BrandController::show()` to only 404 for genuinely missing/cross-tenant records; let other exceptions propagate/log

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Test Coverage (MEDIUM)

- [ ] T017 [P] [US5] Write `Modules/Brand/tests/Feature/BrandControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [ ] T018 Consolidate toggle-is-active and read-only User surface coverage (builds on T006, T009)

**Checkpoint**: US5 complete.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [ ] T019 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Brand` files
- [ ] T020 Run `specs/034-brand-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T021 Update `specs/SPEC-KIT-BACKLOG.md` row for `034-brand-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — the NON-NEGOTIABLE fix, must land first.
- **US2 (Phase 3)**: Independent of US1.
- **US3 (Phase 4)**: Independent; purely presentation-layer.
- **US4 (Phase 5)**: Depends on T005 (same controller).
- **US5 (Phase 6)**: Depends on T002 and benefits from US1/US2's test tasks being written first.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (vendor tenant resolution) — the Critical/NON-NEGOTIABLE fix, alone restores vendor brand-browsing functionality.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2/US3/US4/US5 — High/Low, can proceed in any order once US1 is verified.

## Cross-reference (047-shipping-audit)

`specs/047-shipping-audit` (Shipping module audit, merged to `master`) closed
the rollout-wide `App\Traits\ResolvesTenantContext::resolvedTenantId()`
`vendor-api` branch bug. **Correction to 034's earlier framing:** Brand was
**never** a consumer of that shared trait — `BrandController::tenantId()`
(both Tenant and Vendor surfaces) is a local method that reads the
middleware-merged `request()->input('tenant_id')`, and `BrandService` has its
own local `resolvedTenantId()`. So the shared-trait change in 047 did not
affect Brand; Brand's already-correct middleware mount + local lazy read is
the exact pattern 047 copied into Shipping's Vendor controller.

