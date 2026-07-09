# Tasks: Pricing Module — Compliance Audit

**Input**: Design documents from `/specs/036-pricing-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII; Pricing already has registered coverage, this extends it.

**Organization**: US1 = Vendor Tenant Resolution (CRITICAL), US2 = Layering Compliance (CRITICAL), US3 = Filter Fix (HIGH), US4 = Documentation Correction (HIGH), US5 = Enum & Migration Convention (MEDIUM), US6 = Test Coverage Extension (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `036-pricing-audit` and working tree is clean (`git status`)

---

## Phase 2: US1 — Vendor Tenant Resolution (CRITICAL)

- [ ] T002 [US1] Create `Modules/Pricing/App/Http/Middleware/ResolveVendorTenantMiddleware.php` (mirrors `030`/`034`/`035` design)
- [ ] T003 [US1] Register the middleware on Pricing's vendor-api route group in `Modules/Pricing/App/Providers/PricingServiceProvider.php`
- [ ] T004 [US1] Update `Modules/Pricing/App/Services/ProductPriceService.php` to use the middleware-resolved `tenant_id` for vendor-context calls instead of `resolvedTenantId()`
- [ ] T005 [US1] Feature test: `ProductPriceVendorDualScopingTest.php` — approved workspace returns correct prices, non-approved/missing header returns 404 (depends on T002-T004)

**Checkpoint**: US1 complete — NON-NEGOTIABLE Principle IV gap closed.

---

## Phase 3: US2 — Layering Compliance (CRITICAL)

- [ ] T006 [US2] Create `Modules/Pricing/App/Contracts/CouponPriceResolverInterface.php`
- [ ] T007 [P] [US2] Create `Modules/Pricing/App/Contracts/PromotionPriceResolverInterface.php`
- [ ] T008 [P] [US2] Create `Modules/Pricing/App/Contracts/PriceListResolverInterface.php`
- [ ] T009 [US2] Update `CouponStage.php` to depend on `CouponPriceResolverInterface` instead of `Modules\Coupon\App\Models\*` directly (depends on T006)
- [ ] T010 [P] [US2] Update `PromotionStage.php` the same way (depends on T007)
- [ ] T011 [P] [US2] Update `BasePriceStage.php`'s PriceList access the same way (depends on T008)
- [ ] T012 [US2] Bind all three interfaces to their concrete implementations in `PricingServiceProvider::register()` (depends on T006-T008)
- [ ] T013 [US2] Regression test: pipeline output unchanged for a fixed set of coupon/promotion/price-list inputs before/after the refactor (depends on T009-T012)

**Checkpoint**: US2 complete — NON-NEGOTIABLE Principle II gap closed.

---

## Phase 4: US3 — Filter Fix (HIGH)

- [ ] T014 [US3] Rename (or alias) `ProductPriceFilter::activeOnly()` to `active()` so the `active` request key is honored
- [ ] T015 [US3] Feature test: `active=1`/`active=0` filters correctly on Tenant and Vendor surfaces, in `Modules/Pricing/tests/Feature/ProductPriceActiveFilterTest.php` (depends on T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Documentation Correction (HIGH)

- [ ] T016 [US4] Update `documentation/dependency-map.md`'s Mermaid diagram to list Pricing's full real dependencies (`Product, Coupon, FlashSale, Promotion, PriceList, Tax`)
- [ ] T017 [P] [US4] Update the corresponding dependency table row to match

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Enum & Migration Convention (MEDIUM)

- [ ] T018 [P] [US5] Add the standard helper set to `Modules/Pricing/App/Enums/ProductPriceType.php`
- [ ] T019 [US5] Remove the dead `currentGuardIsAdmin()` branch from `ProductPriceService` (per Clarifications)
- [ ] T020 Document the `foreignId()->constrained()->cascadeOnDelete()` convention requirement for any future Pricing migration (note in module README or plan, no code change needed today)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Test Coverage Extension (MEDIUM)

- [ ] T021 [US6] Extend `PriceResolverPipelineTest` (or add a sibling) to cover the full base→flash-sale→promotion→coupon→tax pipeline end-to-end (builds on T013)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T022 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Pricing` files
- [ ] T023 Run `specs/036-pricing-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T024 Update `specs/SPEC-KIT-BACKLOG.md` row for `036-pricing-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1/US2 (Phases 2-3)**: No dependency on each other — both NON-NEGOTIABLE, must land first.
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Independent, documentation-only.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Depends on US2's refactor (T013) being in place.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 + US2 (the two Critical/NON-NEGOTIABLE fixes).
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4/US5/US6 — High/Medium, can proceed in any order once US1/US2 are verified.
