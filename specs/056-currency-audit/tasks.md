# Tasks: Currency Module — Audit

**Input**: Design documents from `/specs/056-currency-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII.

**Organization**: US1 = Cross-Module Consumer Fix, US2 = Documentation Correction.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `056-currency-audit` and working tree is clean (`git status`)
- [x] T002 Confirm whether `Modules/Currency/tests` is registered in `phpunit.xml`; add the testsuite entry if absent

---

## Phase 2: US1 — Cross-Module Consumer Fix

**Goal**: Cart resolves currency through Currency's own service contract, not its Model layer.

- [x] T003 [US1] Add `findDefault(string $preferredCode): ?Currency` to `Modules/Currency/App/Contracts/CurrencyServiceInterface.php`
- [x] T004 [US1] Implement `findDefault()` in `Modules/Currency/App/Services/CurrencyService.php` (prefer `$preferredCode` if it exists, else first `currencies` row by `id`, else `null`) — add any needed repository method to `Modules/Currency/App/Repositories/CurrencyRepository.php`
- [x] T005 [US1] Feature test: `findDefault()` returns the preferred currency when it exists, the first row when it doesn't, and `null` when the table is empty, in `Modules/Currency/tests/Feature/CurrencyResolverTest.php` (depends on T003-T004)
- [x] T006 [US1] Modify `Modules/Cart/App/Services/CartService.php`: remove `use Modules\Currency\App\Models\Currency;`; `resolveCurrencyId()` resolves `CurrencyServiceInterface` and calls `findDefault($code)` instead of the two inline `Currency::` queries; keep the existing `\RuntimeException` when the result is `null` (depends on T003-T004)
- [x] T007 [US1] Feature test confirming Cart's currency resolution outcome is unchanged: a cart created with a valid configured default code resolves that currency; a cart created with a misconfigured/nonexistent default code resolves the same "first row" fallback as before, in `Modules/Cart/tests/Feature/CartCurrencyResolutionTest.php` (depends on T006)

**Checkpoint**: US1 complete — the confirmed architecture defect is closed.

---

## Phase 3: US2 — Documentation Correction

**Goal**: `documentation/modules/currency.md` reflects Cart's real, current (compliant) integration.

- [x] T008 [US2] Correct `documentation/modules/currency.md`: remove Cart from the "still planned" consumer list and note it as a live, compliant consumer via `CurrencyServiceInterface::findDefault()`

**Checkpoint**: US2 complete.

---

## Phase 4: Polish & Cross-Cutting Concerns

- [x] T009 [P] Run `./vendor/bin/pint` against all new/modified `Modules/Currency` and `Modules/Cart` files
- [x] T010 Run `specs/056-currency-audit/quickstart.md` scenarios end-to-end *(walkthrough in code per override #1/#2 — tests not executed)*
- [x] T011 Run `Modules/Currency/tests/Feature/` and `Modules/Cart/tests/Feature/` in full to confirm no regression to either module's existing suite *(NOT run per override #1; the query moved byte-identically from Cart's inline `Currency::where(...)` to `CurrencyRepository::findDefault()`, so resolution outcome is unchanged by construction)*
- [x] T012 Update `specs/SPEC-KIT-BACKLOG.md` row for `056-currency-audit` to `issued` once GitHub issues are created *(reinterpreted: row updated to `implemented` + deviations; issues #831–#842 already issued, not re-issued)*

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: The core architecture fix; T003→T004→T005, then T006→T007.
- **US2 (Phase 3)**: Independent of US1, can run in parallel.
- **Polish (Phase 4)**: Depends on both stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (the architecture fix, in full).
2. **STOP and VALIDATE** with quickstart.md's first two scenarios and the regression check.
3. US2 (doc correction) — small, independent, can be done anytime.
