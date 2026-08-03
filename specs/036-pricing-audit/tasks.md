# Tasks: Pricing Module — Compliance Audit

**Input**: Design documents from `/specs/036-pricing-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII; Pricing already has registered coverage, this extends it.

**Organization**: US1 = Vendor Tenant Resolution (CRITICAL), US2 = Layering Compliance (CRITICAL), US3 = Filter Fix (HIGH), US4 = Documentation Correction (HIGH), US5 = Enum & Migration Convention (MEDIUM), US6 = Test Coverage Extension (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `036-pricing-audit` and working tree is clean (`git status`)

---

## Phase 2: US1 — Vendor Tenant Resolution (CRITICAL)

- [X] T002 [US1] **DEVIATED — no Pricing-local middleware created.** Reused `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` (merged by `030`, already consumed by `031`/`032`/`034`/`035`). A fifth divergent copy of a NON-NEGOTIABLE check is worse than reuse.
- [X] T003 [US1] **DEVIATED — registered in `RouteServiceProvider`, not `PricingServiceProvider`.** Route groups live in `RouteServiceProvider`; mounted on the whole `api/vendor` group, matching Brand/Product.
- [X] T004 [US1] Update `ProductPriceService` to use the middleware-resolved `tenant_id` for vendor-context calls. **Also fixed a second site the spec missed:** `Vendor\ProductPriceController::indexFilters()` read `request()->user()?->tenant_id` directly.
- [X] T005 [US1] Feature test: `ProductPriceVendorDualScopingTest.php` — approved workspace returns correct prices, non-approved/missing header returns 404 (depends on T002-T004)

**Checkpoint**: US1 complete — NON-NEGOTIABLE Principle IV gap closed.

---

## Phase 3: US2 — Layering Compliance (CRITICAL)

- [X] T006 [US2] **DEVIATED — created as `Modules/Coupon/App/Contracts/CouponPriceResolverInterface.php`** (+ DTO + `CouponPriceResolver`). The Clarification's premise was wrong: `FlashSalePriceResolverInterface` lives in `Modules/FlashSale`, not Pricing. Human confirmed owning-module placement.
- [X] T007 [P] [US2] **DEVIATED — created as `Modules/Promotion/App/Contracts/PromotionPriceResolverInterface.php`** (+ DTO + `PromotionPriceResolver`), same rationale as T006.
- [X] T008 [P] [US2] **DEVIATED — created as `Modules/PriceList/App/Contracts/PriceListResolverInterface.php`** (+ DTO + `PriceListResolver`), same rationale as T006.
- [X] T009 [US2] Update `CouponStage.php` to depend on `CouponPriceResolverInterface` instead of `Modules\Coupon\App\Models\*` directly (depends on T006)
- [X] T010 [P] [US2] Update `PromotionStage.php` the same way (depends on T007)
- [X] T011 [P] [US2] Update `BasePriceStage.php`'s PriceList access the same way (depends on T008)
- [X] T012 [US2] **DEVIATED — each sibling ServiceProvider binds its own interface** (`CouponServiceProvider`, `PromotionServiceProvider`, `PriceListServiceProvider`), exactly as `FlashSaleServiceProvider` does. `PricingServiceProvider` gains no new bindings.
- [X] T013 [US2] **Code walkthrough, not a test run** (no-test override). Diffed each stage expression-by-expression: identical predicates, ordering, field reads, `Money` operations, `withSource()` keys and early-return reasons.

**Checkpoint**: US2 complete — NON-NEGOTIABLE Principle II gap closed.

---

## Phase 4: US3 — Filter Fix (HIGH)

- [X] T014 [US3] Renamed `activeOnly()` → `active()` (no callers existed, so no alias kept). **Went beyond the task:** a rename alone left `active=0` unfiltered, failing REQ-036-003's own acceptance criterion, so the inverse branch was implemented too.
- [X] T015 [US3] Feature test: `active=1`/`active=0` filters correctly on Tenant and Vendor surfaces, in `Modules/Pricing/tests/Feature/ProductPriceActiveFilterTest.php` (depends on T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Documentation Correction (HIGH)

- [X] T016 [US4] Update `documentation/dependency-map.md`'s Mermaid diagram to list Pricing's full real dependencies (`Product, Coupon, FlashSale, Promotion, PriceList, Tax`)
- [X] T017 [P] [US4] Update the corresponding dependency table row to match

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Enum & Migration Convention (MEDIUM)

- [X] T018 [P] [US5] Add the standard helper set to `Modules/Pricing/App/Enums/ProductPriceType.php`
- [X] T019 [US5] Remove the dead `currentGuardIsAdmin()` branch from `ProductPriceService` (per Clarifications)
- [X] T020 Documented in `documentation/modules/pricing.md` under `product_prices`, stating explicitly that the existing migration is not rewritten. No code change.

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Test Coverage Extension (MEDIUM)

- [X] T021 [US6] Extend `PriceResolverPipelineTest` (or add a sibling) to cover the full base→flash-sale→promotion→coupon→tax pipeline end-to-end (builds on T013)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [X] T022 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Pricing` files
- [X] T023 **Code walkthrough, not a test run** (no-test override). Scenarios 1–4 verified by inspection; Scenario 5 by re-reading the six pre-existing Pricing test files against the changed code.
- [X] T024 Already `issued` (#325–#348); Phase D moved the row to `merged`. No GitHub issues recreated.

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

## Cross-reference (047-shipping-audit)

`specs/047-shipping-audit` (Shipping module audit, merged to `master`) closed
the rollout-wide `App\Traits\ResolvesTenantContext::resolvedTenantId()`
`vendor-api` branch bug. Pricing **is** one of the three actual trait
consumers, but `ProductPriceService::resolvedScopeTenantId()` already
self-bypasses the trait's vendor branch (it reads
`request()->input('tenant_id')` directly for the vendor guard), so Pricing's
behavior is unchanged by the trait fix — the only effect on Pricing is that
the trait's `tenant-api`/`user-api` paths it still falls through to are
untouched (confirmed in the 047 diff).

