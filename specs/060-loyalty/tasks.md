# Tasks: Loyalty Module — Implementation

**Input**: Design documents from `/specs/060-loyalty/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Tenant-Scoped Program Code, US2 = Account Provisioning, US3 = Delivery-Triggered Earning with Clawback, US4 = Atomic Redemption, US5 = Checkout Preview, US6 = Tier Recalculation and Expiry.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `060-loyalty` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Loyalty/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Loyalty/App/Enums/LoyaltyTransactionType.php` — backed enum, 7 values, with the standard helper set
- [ ] T004 Add enum cast to `LoyaltyTransaction` model

---

## Phase 2: US1 — Tenant-Scoped Program Code (foundational)

**Goal**: `loyalty_programs.code` uniqueness matches the per-tenant convention.

- [ ] T005 [US1] Create migration `Modules/Loyalty/database/migrations/2026_07_10_xxxxxx_fix_loyalty_programs_code_unique_per_tenant.php`: `up()` drops the global unique index on `code`, adds `unique(['tenant_id', 'code'])`; `down()` reverses both steps
- [ ] T006 [US1] Feature test: two different tenants can each create `code = 'DEFAULT'`; the same tenant creating a second `DEFAULT` row is rejected, in `Modules/Loyalty/tests/Feature/ProgramCodeUniquenessTest.php` (depends on T005)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Account Provisioning

**Goal**: A user's loyalty account is provisioned lazily, scoped per tenant.

- [ ] T007 [US2] Create `Modules/Loyalty/App/Contracts/LoyaltyServiceInterface.php`
- [ ] T008 [US2] Create `Modules/Loyalty/App/Repositories/{LoyaltyProgramRepository,LoyaltyTierRepository,LoyaltyAccountRepository,LoyaltyTransactionRepository}.php` extending `CustomBaseRepository`
- [ ] T009 [US2] Implement `LoyaltyService::getOrCreateAccount()` — idempotent per `(tenant_id, user_id)`
- [ ] T010 [US2] Feature test: repeated calls for the same user/tenant pair return the same account, never duplicating, in `Modules/Loyalty/tests/Feature/AccountProvisioningTest.php` (depends on T007-T009)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Delivery-Triggered Earning with Clawback

**Goal**: Points are awarded only at delivery; refunds claw back proportionally; no earn-redeem loop.

- [ ] T011 [US3] Implement `LoyaltyService::awardPoints()`: `FLOOR(qualifying_amount × points_per_currency_unit)` where `qualifying_amount` excludes any points-paid/gift-card-paid portion of the order (per Clarifications/R4); writes an `earn`-type `LoyaltyTransaction`; calls `recalculateTier()` afterward
- [ ] T012 [US3] Implement `LoyaltyService::revokePoints()`: proportional clawback based on refunded-amount ÷ original-amount, writes a `manual_debit`-type (or dedicated clawback) `LoyaltyTransaction`, never overdrawing the account below `0`
- [ ] T013 [US3] Feature test: points are never awarded before `delivered`; a 50% refund claws back 50% of the originally-earned points, not the full amount; an order paid partly with redeemed points earns no points on that portion, in `Modules/Loyalty/tests/Feature/EarningClawbackTest.php` (depends on T011-T012)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Atomic Redemption

**Goal**: No concurrent redemption attempt can ever overdraw an account's points balance.

- [ ] T014 [US4] Implement `LoyaltyService::redeemPoints()`: `DB::transaction()` + `lockForUpdate()` on the `LoyaltyAccount` row, enforces `min_redemption_points` and `max_redemption_percentage`, writes a `redeem`-type `LoyaltyTransaction`
- [ ] T015 [US4] Feature test: a redemption below `min_redemption_points` or exceeding the account's balance is rejected with a specific reason; two concurrent redemption attempts against the same account never both succeed if their combined total would overdraw the balance, in `Modules/Loyalty/tests/Feature/AtomicRedemptionTest.php` (depends on T014)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Checkout Preview (Cart Integration)

**Goal**: A customer sees an accurate total reduction when applying points to their cart, with no permanent debit until delivery.

- [ ] T016 [US5] Add `pointsToRedeem: int` to `Modules/Pricing/App/DTOs/PriceContext.php` (alongside `giftCardCodes` from 059)
- [ ] T017 [US5] Create `Modules/Pricing/App/Services/Stages/LoyaltyStage.php`: read-only validation against balance/caps via `LoyaltyServiceInterface`, computes discount, applies via `$quote->withAmounts(...)` — no database write
- [ ] T018 [US5] Register `LoyaltyStage` in `Modules/Pricing/App/Services/PriceResolver.php`'s pipeline, positioned after `GiftCardStage` (059), before `TaxStage`
- [ ] T019 [US5] Add real `POST /cart/loyalty-points {points_to_redeem}` / `DELETE /cart/loyalty-points` endpoints to Cart's User controller (or `CartService` addition), replacing any stub behavior
- [ ] T020 [US5] Feature test: applying a valid redemption reduces the cart's quoted `grand_total`, capped at `max_redemption_percentage`; zero `LoyaltyTransaction` rows exist after preview-only application, in `Modules/Pricing/tests/Feature/LoyaltyStageTest.php` (depends on T016-T019)

**Checkpoint**: US5 complete — Loyalty's core MVP redemption story is now testable end-to-end.

---

## Phase 7: US6 — Tier Recalculation and Expiry

**Goal**: Tier upgrades happen immediately; expiry runs on schedule without ever expiring points early.

- [ ] T021 [US6] Implement `LoyaltyService::recalculateTier()` — re-evaluates against `LoyaltyTier.min_points_required` (by `lifetime_points_earned`), updates `tier_id` immediately when a threshold is crossed
- [ ] T022 [US6] Implement `LoyaltyService::expirePoints()` and `Modules/Loyalty/App/Jobs/ExpireLoyaltyPointsJob.php` (scheduled daily) — writes an `expire`-type `LoyaltyTransaction` only for batches past their `expires_at`
- [ ] T023 [US6] Feature test: crossing a tier threshold updates `tier_id` immediately; a scheduled expiry run never expires points before their recorded `expires_at`, in `Modules/Loyalty/tests/Feature/TierRecalculationTest.php` (depends on T021-T022)

**Checkpoint**: US6 complete.

---

## Phase 8: RBAC and Surfaces (cross-cutting)

- [ ] T024 Create `Modules/Loyalty/config/{acl,tenant_acl}.php` registering the doc's permission keys (`loyalty.program.manage`, `loyalty.tiers.manage`, `loyalty.accounts.view/adjust`, `loyalty.export`); confirm no `vendor_acl.php` is needed (correctly out of scope)
- [ ] T025 Register configs + bind `LoyaltyServiceInterface` in `LoyaltyServiceProvider`
- [ ] T026 Create `Modules/Loyalty/App/Http/Controllers/{Admin,Tenant}/*Controller.php` and replace the `User/LoyaltyController` stub with real endpoints; wire `admin-api.php`/`tenant-api.php`/`user-api.php`
- [ ] T027 Create `Modules/Loyalty/App/Http/Requests/Tenant/{LoyaltyProgram,LoyaltyTier}/*Request.php` with `failedValidation()` overrides
- [ ] T028 Create `Modules/Loyalty/App/resources/{Admin,Tenant,User}/Loyalty*/*Resource*.php`
- [ ] T029 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/Loyalty/tests/Feature/LoyaltyControllerTest.php` (depends on T024-T028)

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T030 [P] Run `./vendor/bin/pint` against all new `Modules/Loyalty` and `Modules/Pricing` files
- [ ] T031 Run `specs/060-loyalty/quickstart.md` scenarios end-to-end
- [ ] T032 Run `Modules/Pricing/tests/Feature/` in full to confirm the new `LoyaltyStage` doesn't regress `GiftCardStage`/`CouponStage`/`FlashSaleStage`/`PromotionStage`/`TaxStage`
- [ ] T033 Update `documentation/modules/loyalty.md`: reconcile the earning-trigger contradiction per Clarifications; update the stale "Scaffolded" status banner
- [ ] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `060-loyalty` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — schema fix, independent of everything else.
- **US2 (Phase 3)**: Independent of US1, foundational for US3/US4.
- **US3 (Phase 4)**: Depends on US2.
- **US4 (Phase 5)**: Depends on US2 (independent of US3).
- **US5 (Phase 6)**: Depends on US2/US4 (preview validates against redemption logic).
- **US6 (Phase 7)**: Depends on US3 (tier recalculation triggers after earning).
- **RBAC/Surfaces (Phase 8)**: Depends on US1-US6.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (uniqueness fix) → US2 (account provisioning) — smallest independent fixes plus the foundation.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (earning/clawback) → US4 (redemption) — validate with quickstart.md scenarios 2–3.
4. US5 (Cart checkout preview) — validate with quickstart.md scenario 4; this makes the module's core MVP story end-to-end testable.
5. US6 (tier/expiry) → RBAC/Surfaces — closes out Loyalty end to end.
