# Tasks: Product Module — Compliance Audit

**Input**: Design documents from `/specs/035-product-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this module carries multiple NON-NEGOTIABLE Principle I/IV fixes).

**Organization**: US1 = Vendor Tenant Resolution (CRITICAL), US2 = Variant Ownership IDOR (CRITICAL), US3 = Image Ownership IDOR (HIGH), US4 = Storefront Guest Access (HIGH), US5 = Enum Consistency (MEDIUM), US6 = ACL/Resource Cleanup (LOW), US7 = Test Coverage (HIGH).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `035-product-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Product/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Vendor Tenant Resolution (CRITICAL)

- [ ] T003 [US1] Create `Modules/Product/App/Http/Middleware/ResolveVendorTenantMiddleware.php` (mirrors `030`/`034` design)
- [ ] T004 [US1] Register the middleware on the Vendor Product route group in `Modules/Product/App/Providers/ProductServiceProvider.php`
- [ ] T005 [US1] Update `Modules/Product/App/Http/Controllers/Vendor/ProductController.php` to use the middleware-resolved `tenant_id`
- [ ] T006 [US1] Feature test: `ProductVendorDualScopingTest.php` — approved workspace succeeds, non-approved/missing header returns 404 (depends on T003-T005)

**Checkpoint**: US1 complete — NON-NEGOTIABLE Principle IV gap closed.

---

## Phase 3: US2 — Variant Ownership IDOR (CRITICAL)

- [ ] T007 [US2] Update `Modules/Product/App/Services/ProductVariantService.php::updateVariant()` to accept `productId` and verify `variant->product_id === productId` before mutating
- [ ] T008 [US2] Update `deleteVariant()` the same way
- [ ] T009 [US2] Update `Modules/Product/App/Http/Controllers/Tenant/ProductVariantController.php::update()`/`destroy()` to pass `$productId` into the service calls
- [ ] T010 [US2] Feature test: mismatched `productId`/`variantId` pair returns 404; legitimate pair still succeeds, in `Modules/Product/tests/Feature/ProductVariantOwnershipTest.php` (depends on T007-T009)

**Checkpoint**: US2 complete — NON-NEGOTIABLE Principle I gap closed.

---

## Phase 4: US3 — Image Ownership IDOR (HIGH)

- [ ] T011 [US3] Apply the same ownership-verification fix to the image deletion path (`ProductImageController`/its service)
- [ ] T012 [US3] Feature test: mismatched `productId`/`imageId` pair returns 404, in `Modules/Product/tests/Feature/ProductImageOwnershipTest.php` (depends on T011)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Storefront Guest Access (HIGH)

- [ ] T013 [US4] Remove the forced `auth:user-api` middleware from `Modules/Product/App/Http/Controllers/User/ProductController.php`'s constructor
- [ ] T014 [US4] Update `resolvedTenantId()` to fall back to domain/subdomain-resolved tenant context when unauthenticated, preferring the authenticated user's `tenant_id` when present
- [ ] T015 [US4] Feature test: unauthenticated request succeeds and returns tenant-scoped published products; authenticated request behavior unchanged, in `Modules/Product/tests/Feature/ProductStorefrontGuestAccessTest.php` (depends on T013-T014)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Enum Consistency (MEDIUM)

- [ ] T016 [P] [US5] Add the standard helper set to each of Product's four enums, matching `Modules\Tenant\App\Enums\TenantTypeEnum`'s shape

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — ACL/Resource Cleanup (LOW)

- [ ] T017 [P] [US6] Wire `vendor.products.submit` to the actual submit-for-review action, or remove it from `config/vendor_acl.php` if redundant
- [ ] T018 [P] [US6] Create `AttributeValueCollection` and adopt it in attribute-value list endpoints

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Test Coverage (HIGH)

- [ ] T019 [P] [US7] Write `Modules/Product/tests/Feature/ProductControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [ ] T020 Consolidate variant-generation and translation coverage (builds on T010)

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T021 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Product` files
- [ ] T022 Run `specs/035-product-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T023 Update `specs/SPEC-KIT-BACKLOG.md` row for `035-product-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1/US2 (Phases 2-3)**: No dependency on each other — both NON-NEGOTIABLE, must land first.
- **US3 (Phase 4)**: Independent, same severity class as US2.
- **US4 (Phase 5)**: Independent.
- **US5/US6 (Phases 6-7)**: Independent, low-risk cleanup.
- **US7 (Phase 8)**: Depends on T002 and benefits from US1-US4's test tasks being written first.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 + US2 (the two Critical/NON-NEGOTIABLE fixes).
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4 — High severity, next priority.
4. US5/US6/US7 — Medium/Low, can proceed in any order once US1-US4 are verified.

## Cross-reference (047-shipping-audit)

`specs/047-shipping-audit` (Shipping module audit, merged to `master`) closed
the rollout-wide `App\Traits\ResolvesTenantContext::resolvedTenantId()`
`vendor-api` branch bug. **Correction to 035's earlier framing:** Product was
**never** a consumer of that shared trait — `ProductController` /
`ProductService` resolve vendor tenant scope through the mounted
`ResolveVendorTenantMiddleware` + their own local read, not the shared trait.
So the shared-trait change in 047 did not affect Product.

