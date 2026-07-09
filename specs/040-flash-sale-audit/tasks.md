# Tasks: FlashSale Module — Compliance Audit

**Input**: Design documents from `/specs/040-flash-sale-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Stock Cap Enforcement (HIGH), US2 = Checkout-Time Re-Verification (HIGH), US3 = Race-Safe Status Transitions (MEDIUM), US4 = Tenant-Scoped Variant Enrollment (MEDIUM), US5 = Enum Convention Compliance (LOW), US6 = Documentation Accuracy (MEDIUM), US7 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `040-flash-sale-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/FlashSale/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Stock Cap Enforcement (HIGH)

**Goal**: `sold_count` is atomically incremented and never exceeds `stock_limit`.

- [ ] T003 [US1] Add `FlashSaleProductService::incrementSoldCount(int $flashSaleProductId, int $quantity): bool` using a conditional `UPDATE ... WHERE sold_count + :qty <= stock_limit`
- [ ] T004 [US1] Create `Modules/FlashSale/App/Listeners/IncrementFlashSaleSoldCount.php` listening for the platform's `OrderConfirmed` event, resolving affected `FlashSaleProduct` rows from order line items, and calling T003's method
- [ ] T005 [US1] Register the listener in `Modules/FlashSale/App/Providers/FlashSaleEventServiceProvider.php`
- [ ] T006 [US1] Feature/unit test: concurrent last-unit checkout, exactly one order gets the sale price, in `Modules/FlashSale/tests/Feature/FlashSaleStockCapTest.php` (depends on T003-T005)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Checkout-Time Re-Verification (HIGH)

- [ ] T007 [US2] Ensure `IncrementFlashSaleSoldCount` (or a companion check in the order-confirmation flow) confirms the flash sale is still within its active window before applying the increment; falls back silently to regular price if not (per Clarifications)
- [ ] T008 [US2] Feature test: expired/capped flash sale at order confirmation bills regular price, in `Modules/FlashSale/tests/Feature/FlashSaleStockCapTest.php` (depends on T007, builds on T006)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Race-Safe Status Transitions (MEDIUM)

- [ ] T009 [US3] Wrap `FlashSaleService::activate()/end()/cancel()` in `DB::transaction()` with `lockForUpdate()`
- [ ] T010 [P] [US3] Apply the same wrapping to `ActivateScheduledFlashSales`/`EndExpiredFlashSales` jobs
- [ ] T011 [US3] Feature test: concurrent scheduled-job and manual activation on the same flash sale produce one consistent status, in `Modules/FlashSale/tests/Feature/FlashSaleTransitionRaceTest.php` (depends on T009-T010)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Tenant-Scoped Variant Enrollment (MEDIUM)

- [ ] T012 [US4] Update `Tenant/FlashSaleProduct/StoreFlashSaleProductRequest.php` to validate `product_variant_id` against the requesting tenant's catalog
- [ ] T013 [P] [US4] Update `UpdateFlashSaleProductRequest.php` the same way
- [ ] T014 [US4] Feature test: cross-tenant variant enrollment rejected with 422 (depends on T012-T013)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Enum Convention Compliance (LOW)

- [ ] T015 [US5] Add `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` to `FlashSaleStatus`

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Documentation Accuracy (MEDIUM)

- [ ] T016 [US6] Update `documentation/modules/flash-sale.md` status line from "Scaffolded" to "Implemented" and correct feature descriptions to match actual code

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Test Coverage (MEDIUM)

- [ ] T017 [P] [US7] Write `Modules/FlashSale/tests/Feature/FlashSaleControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [ ] T018 Consolidate price-resolution-window coverage (builds on existing `FlashSalePriceResolver` behavior, confirming no regression)

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T019 [P] Run `./vendor/bin/pint` against all modified/new `Modules/FlashSale` files
- [ ] T020 Run `specs/040-flash-sale-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T021 Update `specs/SPEC-KIT-BACKLOG.md` row for `040-flash-sale-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — land first, US2 builds on it.
- **US2 (Phase 3)**: Depends on US1's listener existing.
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Independent.
- **US7 (Phase 8)**: Depends on T002 and benefits from US1-US4's test tasks being written first.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (stock cap) → US2 (re-verification) — the two High-severity functional gaps, sequenced together since US2 builds on US1's listener.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4/US5/US6/US7 — Medium/Low, can proceed in any order once US1/US2 are verified.
