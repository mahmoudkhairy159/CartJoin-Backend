# Tasks: SettlementPayout Module — Implementation

**Input**: Design documents from `/specs/058-settlement-payout/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Settlement Generation, US2 = Approval and Payout Execution, US3 = Late Adjustment Handling, US4 = Settlement Window Configuration, US5 = Vendor-Scoped Read Access.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `058-settlement-payout` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/SettlementPayout/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/SettlementPayout/App/Enums/{SettlementStatus,PayoutStatus}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `Settlement`/`Payout` models
- [ ] T005 Remove `Modules/SettlementPayout/App/Http/Controllers/User/SettlementPayoutController.php` and empty `Modules/SettlementPayout/routes/user-api.php` (no User surface per doc's Actors table)
- [ ] T006 Create `Modules/SettlementPayout/App/Exceptions/FeatureUnavailableException.php` (for lazy Commission consumption, mirroring `053-order-return`'s exception)

---

## Phase 2: US4 — Settlement Window Configuration (foundational)

**Goal**: A settlement-cadence source exists before generation builds on top of it.

- [ ] T007 [US4] Add `settlementpayout.default_period_days` to `Modules/SettlementPayout/config/config.php`, isolated behind a single method on the service for future per-tenant-vendor override

**Checkpoint**: US4 foundation complete.

---

## Phase 3: US1 — Settlement Generation

**Goal**: A settlement's totals are always reproducible from its own lines.

- [ ] T008 [US1] Create `Modules/SettlementPayout/App/Contracts/SettlementPayoutServiceInterface.php`
- [ ] T009 [US1] Create `Modules/SettlementPayout/App/Repositories/{SettlementRepository,SettlementLineRepository}.php` extending `CustomBaseRepository`
- [ ] T010 [US1] Implement `SettlementPayoutService::generateSettlement()`: resolves `Modules\Commission\App\Contracts\CommissionServiceInterface` lazily via the container, wrapping `BindingResolutionException` in `FeatureUnavailableException`; aggregates `order_item_commissions`/`commission_adjustments` for the vendor/period into a `closed` `Settlement` with one `SettlementLine` per source row, computing totals via `bcmath` (depends on T003-T008)
- [ ] T011 [US1] Feature test: a closed settlement's `net_amount` equals the sum of its own `SettlementLine` rows; a period with zero contributing rows still produces a `Settlement` with `net_amount = 0`; `FeatureUnavailableException` surfaces cleanly if Commission isn't bound, in `Modules/SettlementPayout/tests/Feature/SettlementGenerationTest.php` (depends on T008-T010)

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Approval and Payout Execution

**Goal**: A payout can never be approved/executed against an unverified payout account; payout events are processed idempotently.

- [ ] T012 [US2] Create `Modules/SettlementPayout/App/Repositories/{PayoutRepository,PayoutEventRepository}.php`
- [ ] T013 [US2] Implement `SettlementPayoutService::approve()`: calls `Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface` directly (real, hard dependency) to check for at least one `is_verified = true` account; rejects with a specific reason if none exists; otherwise creates a `pending` `Payout`
- [ ] T014 [US2] Implement `SettlementPayoutService::execute()` (records `provider_reference`, transitions `Payout` toward `paid`/`failed`) and `recordPayoutEvent()` (idempotent on `idempotency_key`, no-op on duplicate); once a `Payout` reaches `paid`, its parent `Settlement` also transitions to `paid`
- [ ] T015 [US2] Feature test: approval fails with a specific reason for an unverified-account vendor and succeeds (creating exactly one `Payout`) for a verified one; a duplicate `idempotency_key` payout event never double-processes; `Settlement` never shows `paid` while its `Payout` is still `pending`/`processing`, in `Modules/SettlementPayout/tests/Feature/PayoutApprovalTest.php` and `PayoutEventIdempotencyTest.php` (depends on T012-T014)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Late Adjustment Handling

**Goal**: A closed/paid settlement's stored totals never change after the fact.

- [ ] T016 [US3] Implement `SettlementPayoutService::dispute()` (marks `disputed`) and ensure `generateSettlement()` for a new period picks up any Commission adjustment rows dated after a prior period's close as a negative line in the *new* period, never editing the prior `Settlement`/`SettlementLine` rows
- [ ] T017 [US3] Feature test: a refund/adjustment dated after period close produces a negative line in the next generated settlement, not a modification to the closed one — the closed settlement's totals are byte-identical before/after, in `Modules/SettlementPayout/tests/Feature/LateAdjustmentTest.php` (depends on T010, T016)

**Checkpoint**: US3 complete.

---

## Phase 6: US5 — Vendor-Scoped Read Access

**Goal**: Vendor visibility never crosses vendor or tenant boundaries.

- [ ] T018 [US5] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `SettlementRepository`/`PayoutRepository` (both tables already store `vendor_id` directly, no join needed) + resolved `tenant_id` + `tenant_vendors.approved` check
- [ ] T019 [US5] Create `Modules/SettlementPayout/App/Http/Controllers/Vendor/SettlementPayoutController.php` (index/show — read-only, settlements + payouts)
- [ ] T020 [US5] Feature test: cross-vendor/cross-tenant access returns 404; own-vendor access succeeds, in `Modules/SettlementPayout/tests/Feature/VendorScopingTest.php` (depends on T018-T019)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T021 Create `Modules/SettlementPayout/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's permission keys (`settlements.*`, `payouts.show`, `payouts.execute`, `payouts.reconcile`)
- [ ] T022 Register configs + bind `SettlementPayoutServiceInterface` in `SettlementPayoutServiceProvider`
- [ ] T023 Create `Modules/SettlementPayout/App/Http/Controllers/{Admin,Tenant}/{Payout,Settlement}Controller.php` (Admin: reconciliation, read-only cross-tenant; Tenant: generate/approve/dispute/execute) and wire `admin-api.php`/`tenant-api.php`/`vendor-api.php`
- [ ] T024 Create `Modules/SettlementPayout/App/Http/Requests/Tenant/Settlement/*Request.php` with `failedValidation()` overrides
- [ ] T025 Create `Modules/SettlementPayout/App/resources/{Admin,Tenant,Vendor}/{Settlement,Payout}/*Resource*.php`
- [ ] T026 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/SettlementPayout/tests/Feature/SettlementPayoutControllerTest.php` (depends on T021-T025)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T027 [P] Run `./vendor/bin/pint` against all new `Modules/SettlementPayout` files
- [ ] T028 Run `specs/058-settlement-payout/quickstart.md` scenarios end-to-end
- [ ] T029 Correct `documentation/modules/settlement-payout.md`: reconcile the Business Feature Brief's `approved`-status contradiction with the actual schema per Clarifications; update the stale "Scaffolded" status banner
- [ ] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `058-settlement-payout` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US4 (Phase 2)**: Foundational — the cadence source must exist before generation builds on it.
- **US1 (Phase 3)**: Depends on US4.
- **US2 (Phase 4)**: Depends on US1 (approval needs a closed settlement to approve).
- **US3 (Phase 5)**: Depends on US1/US2 (late adjustments interact with generation's period logic).
- **US5 (Phase 6)**: Depends on US1/US2 existing (reads their data).
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US4 (cadence config) → US1 (settlement generation) — the core: a settlement's totals are correct and reproducible.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (approval/payout execution) — validate with quickstart.md scenarios 2–3.
4. US3 (late adjustments) → US5 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenarios 4–5; this closes out SettlementPayout end to end.
