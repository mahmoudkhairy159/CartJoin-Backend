# Tasks: Inventory Module — Compliance Audit

**Input**: Design documents from `/specs/049-inventory-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage, including for the untested core reservation engine); this module carries a High-severity Principle I fix.

**Organization**: US1 = Vendor Tenant Scoping on Balances (HIGH), US2 = Dead Fallback Removal (LOW, sequenced after 047), US3 = Engineering Hygiene (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `049-inventory-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Inventory/tests` test suite entry to `phpunit.xml` (currently absent)

---

## Phase 2: US1 — Vendor Tenant Scoping on Balances (HIGH)

**Goal**: Vendor balance listing never crosses tenant boundaries.

- [X] T003 [US1] **DEVIATION — spec mechanism incomplete for Principle IV.** Instead of importing `ResolvesTenantContext` onto the balance controller, mounted `ResolveVendorTenantMiddleware` on Inventory's vendor route group (sibling pattern: Brand/Product/Pricing/Shipping) in `RouteServiceProvider::mapVendorApiRoutes()`, then added a Brand-style lazy `tenantId()` helper reading the middleware-merged `request()->input('tenant_id')`, wired `'tenantId' => $tenantId` into the filter array, and 404-guarded null tenant. Enforces the approved `tenant_vendors` link the trait-only approach would have skipped.
- [X] T004 [US1] Feature test written (not executed) in `Modules/Inventory/tests/Feature/VendorInventoryBalanceTest.php`: dual-tenant vendor sees only active tenant's rows; workspace switch re-filters; missing/invalid header → 404.

**Checkpoint**: US1 complete — the High-severity Principle I gap is closed.

---

## Phase 3: US2 — Dead Fallback Removal (LOW, sequenced after 047)

**Goal**: Remove the now-redundant tenant-resolution fallback once its precondition ships.

- [X] T005 [US2] **NO LONGER BLOCKED — 047 precondition already satisfied on `master` (`39848851`).** Removed the `?? Auth::guard('vendor-api')->user()->tenant_id` fallback in `InventoryAdjustmentController::store()`; single `$tenantId = $this->resolvedTenantId();` path + null → 404 guard before `getDefaultLocation()`. Same edit carried the §6.1 finding (403 → 404 on unowned-variant ownership miss).
- [X] T006 [US2] Feature test written (not executed): adjustment endpoint resolves the correct tenant; missing header → 404; unowned / cross-tenant variant → 404 (not 403).

**Checkpoint**: US2 complete — only after 047 has shipped; do not merge T005 independently.

---

## Phase 4: US3 — Engineering Hygiene (MEDIUM)

- [X] T007 [P] [US3] Added `declare(strict_types=1);` to `Modules/Inventory/App/Providers/InventoryServiceProvider.php`
- [X] T008 [P] [US3] Added `declare(strict_types=1);` to `Modules/Inventory/App/Providers/RouteServiceProvider.php`
- [X] T009 [P] [US3] Added `declare(strict_types=1);` to `Modules/Inventory/App/Providers/EventServiceProvider.php`
- [X] T010 [US3] Verified `grep -L "declare(strict_types=1);" Modules/Inventory/App/Providers/*.php` returns empty
- [X] T011 [US3] Wrote `Modules/Inventory/tests/Feature/ReservationEngineTest.php` (not executed): reservation race, confirm decrements both columns, release zero-floor, adjustment idempotency

**Checkpoint**: US3 complete.

---

## Phase 5: Polish & Cross-Cutting Concerns

- [X] T012 [P] Ran `./vendor/bin/pint --dirty` on modified/new `Modules/Inventory` files (result: passed)
- [X] T013 Quickstart scenarios verified by grep/read walkthrough (no test runner / migrate / queue per Hard Override 1). Scenario 2 (fallback gone) confirmed by grep: `Auth::guard('vendor-api')->user()->tenant_id` has zero hits under `Modules/Inventory/App/`.
- [X] T014 Corrected `documentation/modules/inventory.md` (status banner, `available` derived, movement enum, `InventoryLocationServiceInterface`, `tenant_branch_id`, branch-grant dropped from MVP, Open Decision #1 resolved, vendor enforcement chain) + README matrix row.
- [X] T015 **Issues already created (#658–#672) — no new issues.** Backlog row flipped `issued` → `merged` in Phase D.
- [X] **(unlisted, audit finding)** §6.1 — Vendor adjustment ownership miss returned 403 + hardcoded English; fixed to 404 + `inventory::app.not-found`. Beyond the issued task list (Principle I anti-enumeration).
- [X] **(unlisted, Principle III/IV override)** Mounted `ResolveVendorTenantMiddleware` on Inventory's vendor route group (see T003).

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
