# Tasks: Tax Module — Audit

**Input**: Design documents from `/specs/054-tax-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII; this is also Tax's first `tests/Feature` coverage.

**Organization**: US1 = Tenant-Scoped Code Uniqueness, US2 = Tax Rate Resolution Contract, US3 = Cross-Module Consumer Fix, US4 = Dormant `tax_class_id` Removal.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `054-tax-audit` and working tree is clean (`git status`)
- [x] T002 Confirm whether `Modules/Tax/tests` is registered in `phpunit.xml`; add the testsuite entry if absent

---

## Phase 2: US1 — Tenant-Scoped Code Uniqueness (foundational)

**Goal**: `taxes.code` uniqueness matches the SKU/coupon/slug per-tenant convention.

- [x] T003 [US1] Create migration `Modules/Tax/database/migrations/2026_07_10_xxxxxx_fix_taxes_code_unique_per_tenant.php`: `up()` drops the global unique index on `code`, adds `unique(['tenant_id', 'code'])`; `down()` reverses both steps
- [x] T004 [US1] Feature test: two different tenants can each create `code = 'VAT'`; the same tenant creating a second `VAT` row is rejected, in `Modules/Tax/tests/Feature/TaxCodeUniquenessTest.php` (depends on T003)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Tax Rate Resolution Contract

**Goal**: Tax exposes a rate-resolution contract a consumer can bind to, instead of exposing only CRUD.

- [x] T005 [US2] Create `Modules/Tax/App/Contracts/TaxResolverInterface.php` — `resolveRate(int $tenantId): ?string`
- [x] T006 [US2] Create `Modules/Tax/App/Services/TaxResolverService.php` implementing `TaxResolverInterface`, querying the most recent active `Tax` row for the tenant (`where('tenant_id', ...)->where('is_active', true)->orderByDesc('id')->first()`)
- [x] T007 [US2] Bind `TaxResolverInterface::class` to `TaxResolverService::class` in `Modules/Tax/App/Providers/TaxServiceProvider.php`
- [x] T008 [US2] Feature test: a tenant with an active tax row resolves that row's rate; a tenant with no active row resolves `null`, in `Modules/Tax/tests/Feature/TaxResolverTest.php` (depends on T005-T007)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Cross-Module Consumer Fix

**Goal**: Pricing's `TaxStage` no longer reaches into Tax's Model layer directly.

- [x] T009 [US3] Modify `Modules/Pricing/App/Services/Stages/TaxStage.php`: remove `use Modules\Tax\App\Models\Tax;` and the general-rate inline query; resolve `TaxResolverInterface` from the container and call `resolveRate($ctx->tenantId)` instead (depends on T005-T007)
- [x] T010 [US3] Feature/unit test confirming `TaxStage` contains no reference to `Modules\Tax\App\Models\Tax` (static grep-style assertion or reflection check) and that its exclusive/inclusive tax-mode math output is byte-identical to before for a tenant with an active general rate, in `Modules/Pricing/tests/Feature/TaxStageRegressionTest.php` (depends on T009)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Dormant `tax_class_id` Removal

**Goal**: The nonexistent-column SQL-error path can no longer be triggered.

- [x] T011 [US4] In `Modules/Pricing/App/Services/Stages/TaxStage.php`, delete `taxClassIdFor()` and the class-specific branch of the (now-removed, per T009) `resolveRate()` — no code path queries `taxes` by `tax_class_id` (depends on T009)
- [x] T012 [US4] Add a doc comment on `products.tax_class_id`'s migration (or a note in `documentation/modules/product.md` if it exists there) marking the column as schema-ready but currently unused, pending a future tax-class feature
- [x] T013 [US4] Feature test: a product with a manually-set non-null `tax_class_id` added to a cart recalculates successfully (no database error), in `Modules/Pricing/tests/Feature/TaxStageRegressionTest.php` (depends on T011)

**Checkpoint**: US4 complete — the confirmed live defect can no longer occur.

---

## Phase 6: Polish & Cross-Cutting Concerns

- [x] T014 [P] Run `./vendor/bin/pint` against all new/modified `Modules/Tax` and `Modules/Pricing` files
- [x] T015 Run `specs/054-tax-audit/quickstart.md` scenarios 1–3 end-to-end *(walkthrough in code per override #1/#2 — tests/migrations not executed)*
- [x] T016 Run `Modules/Tax/tests/Feature/` and `Modules/Pricing/tests/Feature/` in full to confirm no regression to either module's existing suite *(NOT run per override #1; assertions re-read against the code they exercise)*
- [x] T017 Correct `documentation/modules/tax.md`: note that checkout-time tax calculation is live today via Pricing's `TaxStage` (through `TaxResolverInterface`, not the stale "Future: TaxCalculationService" framing) — replace the "not yet built" note with the actual current architecture
- [x] T018 Update `specs/SPEC-KIT-BACKLOG.md` row for `054-tax-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — independent of US2/US3/US4, can run first or in parallel with US2's early tasks.
- **US2 (Phase 3)**: Independent of US1; must complete before US3 (US3 consumes the contract US2 creates).
- **US3 (Phase 4)**: Depends on US2.
- **US4 (Phase 5)**: Depends on US3 (removes code introduced/touched by the T009 edit).
- **Polish (Phase 6)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (uniqueness fix) — smallest independent, immediately valuable fix.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (resolver contract) → US3 (consumer fix) → US4 (remove dead lookup path) — closes the live SQL-error defect end-to-end.
4. Validate with quickstart.md scenarios 2–3 and the regression check; this closes out the Tax audit.
