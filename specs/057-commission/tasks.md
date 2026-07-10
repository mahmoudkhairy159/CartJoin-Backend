# Tasks: Commission Module — Implementation

**Input**: Design documents from `/specs/057-commission/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Rate Resolution, US2 = Immutable Commission Snapshot, US3 = Clawback on Refund, US4 = Manual Adjustment, US5 = Vendor-Scoped Read Access.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `057-commission` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Commission/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Commission/App/Enums/{CommissionRuleType,CommissionRuleStatus}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `CommissionRule` model
- [ ] T005 Remove `Modules/Commission/App/Http/Controllers/User/CommissionController.php` and empty `Modules/Commission/routes/user-api.php` (no User surface per doc's Actors table)

---

## Phase 2: US1 — Rate Resolution

**Goal**: A deterministic, traceable commission rate resolves for any vendor/category combination.

- [ ] T006 [US1] Create `Modules/Commission/App/Contracts/CommissionServiceInterface.php`
- [ ] T007 [US1] Create `Modules/Commission/App/Repositories/CommissionRuleRepository.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Implement `CommissionService::resolveRate()`: highest-priority active vendor rule (category-filtered if the rule specifies one) → tenant-default rule (`vendor_id`/`category_id` both null) → `tenant_vendors.commission_percentage` → `config('commission.default_percentage')`; returns the rate plus its resolution source
- [ ] T009 [US1] Add `commission.default_percentage` to `Modules/Commission/config/config.php`
- [ ] T010 [US1] Feature test: vendor rule beats tenant-default; tenant-default beats `tenant_vendors`; `tenant_vendors` beats platform default; resolution source is correctly reported for each case, in `Modules/Commission/tests/Feature/RateResolutionTest.php` (depends on T006-T009)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Immutable Commission Snapshot

**Goal**: A commission calculation writes one immutable, idempotent record per order item.

- [ ] T011 [US2] Create `Modules/Commission/App/Repositories/OrderItemCommissionRepository.php`
- [ ] T012 [US2] Implement `CommissionService::calculate()`: resolves the rate via `resolveRate()`, computes `commission_amount` via `bcmath` from the order item's gross snapshot, writes one `OrderItemCommission` row inside `DB::transaction()` with a uniqueness guard (`order_item_id` check) making repeat calls a no-op returning the existing row
- [ ] T013 [US2] Feature test: calling `calculate()` twice for the same order item produces exactly one row; a later `CommissionRule` change does not retroactively alter an already-calculated row, in `Modules/Commission/tests/Feature/CommissionSnapshotTest.php` (depends on T011-T012)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Clawback on Refund

**Goal**: A refund produces a proportional reversal entry, never a silent edit.

- [ ] T014 [US3] Create `Modules/Commission/App/Repositories/CommissionAdjustmentRepository.php`
- [ ] T015 [US3] Implement `CommissionService::reverse()`: computes the proportional clawback (`refundedGrossAmount / originalGrossAmount * commission_amount`, capped at the original commission amount) via `bcmath`, writes a negative `CommissionAdjustment`, never touches the original `OrderItemCommission` row
- [ ] T016 [US3] Feature test: a 50% refund produces a 50% clawback adjustment; the original `OrderItemCommission` row is byte-identical before/after; an over-refund attempt is capped, not negative-overshot, in `Modules/Commission/tests/Feature/ClawbackTest.php` (depends on T014-T015)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Manual Adjustment

**Goal**: A Tenant Admin can record an attributable, reasoned manual adjustment.

- [ ] T017 [US4] Implement `CommissionService::recordAdjustment()` — requires `reason`, captures the acting admin via `nullableMorphs('actor')`
- [ ] T018 [US4] Create `Modules/Commission/App/Http/Requests/Tenant/CommissionAdjustment/StoreCommissionAdjustmentRequest.php` with `failedValidation()` override, `reason` required
- [ ] T019 [US4] Create `Modules/Commission/App/Http/Controllers/Tenant/CommissionAdjustmentController.php` (store only)
- [ ] T020 [US4] Feature test: an adjustment without `reason` is rejected (422); a valid adjustment is attributed to the acting admin, in `Modules/Commission/tests/Feature/ManualAdjustmentTest.php` (depends on T017-T019)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Vendor-Scoped Read Access

**Goal**: Vendor visibility never crosses vendor or tenant boundaries.

- [ ] T021 [US5] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `OrderItemCommissionRepository`/`CommissionAdjustmentRepository`, joining `order_item_commissions.vendor_id`/`commission_adjustments.vendor_id` directly (both already store `vendor_id`, no join needed) + resolved `tenant_id` + `tenant_vendors.approved` check
- [ ] T022 [US5] Create `Modules/Commission/App/Http/Controllers/Vendor/CommissionController.php` (index/show/rate — read-only)
- [ ] T023 [US5] Feature test: cross-vendor/cross-tenant access returns 404; own-vendor access succeeds, in `Modules/Commission/tests/Feature/VendorScopingTest.php` (depends on T021-T022)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T024 Create `Modules/Commission/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's permission keys (`commission-rules.*`, `commissions.show`, `commission-adjustments.create`, `commission-settings.manage`)
- [ ] T025 Register configs + bind `CommissionServiceInterface` in `CommissionServiceProvider`
- [ ] T026 Create `Modules/Commission/App/Http/Controllers/{Admin,Tenant}/CommissionRuleController.php` (Admin: read-only cross-tenant; Tenant: full CRUD + preview action) and wire `admin-api.php`/`tenant-api.php`/`vendor-api.php`
- [ ] T027 Create `Modules/Commission/App/Http/Requests/{Admin,Tenant}/CommissionRule/{Store,Update}CommissionRuleRequest.php` with `failedValidation()` overrides
- [ ] T028 Create `Modules/Commission/App/resources/{Admin,Tenant,Vendor}/{CommissionRule,Commission,CommissionAdjustment}/*Resource*.php`
- [ ] T029 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/Commission/tests/Feature/CommissionControllerTest.php` (depends on T024-T028)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T030 [P] Run `./vendor/bin/pint` against all new `Modules/Commission` files
- [ ] T031 Run `specs/057-commission/quickstart.md` scenarios end-to-end
- [ ] T032 Correct `documentation/modules/commission.md`: fix the stale `Modules\MarketplaceOperations\App\Commission` namespace header to `Modules\Commission\App`; reconcile the product/category/vendor precedence contradiction per Clarifications; update the stale "Scaffolded" status banner
- [ ] T033 Update `specs/SPEC-KIT-BACKLOG.md` row for `057-commission` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — rate resolution underlies calculation.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US2 (clawback needs an original snapshot to reverse against).
- **US4 (Phase 5)**: Independent of US2/US3, can run in parallel with them after US1.
- **US5 (Phase 6)**: Depends on US2/US3/US4 existing (reads their data).
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5 (wires the full surface once underlying logic exists).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (rate resolution) → US2 (immutable snapshot) — the core: a commission calculates correctly and deterministically.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (clawback) → US4 (manual adjustment) — validate with quickstart.md scenario 3.
4. US5 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out Commission end to end.
