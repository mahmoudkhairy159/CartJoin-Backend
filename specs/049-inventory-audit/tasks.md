# Tasks: Inventory Module — Compliance Audit

**Input**: Design documents from `/specs/049-inventory-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage, including for the untested core reservation engine); this module carries a High-severity Principle I fix.

**Organization**: US1 = Vendor Tenant Scoping on Balances (HIGH), US2 = Dead Fallback Removal (LOW, sequenced after 047), US3 = Engineering Hygiene (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `049-inventory-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Inventory/tests` test suite entry to `phpunit.xml` (currently absent)

---

## Phase 2: US1 — Vendor Tenant Scoping on Balances (HIGH)

**Goal**: Vendor balance listing never crosses tenant boundaries.

- [ ] T003 [US1] In `Modules/Inventory/App/Http/Controllers/Vendor/InventoryBalanceController.php`, add `use App\Traits\ResolvesTenantContext;`, resolve `$tenantId = $this->resolvedTenantId();`, and add `'tenantId' => $tenantId` to the filter array passed to `InventoryBalance::filter()`
- [ ] T004 [US1] Feature test: a Vendor Admin with balances in two tenants only sees the active tenant's rows, in `Modules/Inventory/tests/Feature/VendorInventoryBalanceTest.php` (depends on T003)

**Checkpoint**: US1 complete — the High-severity Principle I gap is closed.

---

## Phase 3: US2 — Dead Fallback Removal (LOW, sequenced after 047)

**Goal**: Remove the now-redundant tenant-resolution fallback once its precondition ships.

- [ ] T005 [US2] **BLOCKED until `047-shipping-audit`'s `ResolvesTenantContext` fix is merged.** In `Modules/Inventory/App/Http/Controllers/Vendor/InventoryAdjustmentController.php::store()`, change `$tenantId = $this->resolvedTenantId() ?? Auth::guard('vendor-api')->user()->tenant_id;` to `$tenantId = $this->resolvedTenantId();`
- [ ] T006 [US2] Feature test: confirm the adjustment endpoint still resolves the correct tenant after the simplification, in `Modules/Inventory/tests/Feature/VendorInventoryBalanceTest.php` (depends on T005)

**Checkpoint**: US2 complete — only after 047 has shipped; do not merge T005 independently.

---

## Phase 4: US3 — Engineering Hygiene (MEDIUM)

- [ ] T007 [P] [US3] Add `declare(strict_types=1);` to `Modules/Inventory/App/Providers/InventoryServiceProvider.php`
- [ ] T008 [P] [US3] Add `declare(strict_types=1);` to `Modules/Inventory/App/Providers/RouteServiceProvider.php`
- [ ] T009 [P] [US3] Add `declare(strict_types=1);` to `Modules/Inventory/App/Providers/EventServiceProvider.php`
- [ ] T010 [US3] Verify with `grep -L "declare(strict_types=1);" Modules/Inventory/App/Providers/*.php` returning empty output (depends on T007-T009)
- [ ] T011 [US3] Write `Modules/Inventory/tests/Feature/ReservationEngineTest.php` covering: concurrent reservation race (only one succeeds when stock is insufficient for both), `confirmReservation()` decrementing both `on_hand`/`reserved`, `releaseReservation()`'s zero-floor, and `applyAdjustment()`'s idempotency on a second call

**Checkpoint**: US3 complete.

---

## Phase 5: Polish & Cross-Cutting Concerns

- [ ] T012 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Inventory` files
- [ ] T013 Run `specs/049-inventory-audit/quickstart.md` scenarios 1, 3, 4 end-to-end now; scenario 2 only after 047 ships
- [ ] T014 Correct the stale "Scaffolded — stubs" status banner in `documentation/modules/inventory.md`; correct the `available`-as-stored-column schema table entry to reflect it's derived; correct the MVP user story's branch-grant sentence per this spec's Clarifications
- [ ] T015 Update `specs/SPEC-KIT-BACKLOG.md` row for `049-inventory-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — lands first, independent of 047.
- **US2 (Phase 3)**: Hard-blocked on `047-shipping-audit` shipping first — do not merge T005 before then.
- **US3 (Phase 4)**: Fully independent — can run in parallel with US1.
- **Polish (Phase 5)**: T013's full validation depends on US2 having landed; the rest can proceed immediately.

## Implementation Strategy

### MVP First

1. Setup → US1 (tenant scoping) — the highest-value, immediately-mergeable fix.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (strict types + reservation engine tests) — can proceed in parallel with US1.
4. US2 — only once `047-shipping-audit` has actually shipped; track as a follow-up, not part of this spec's immediate merge.
