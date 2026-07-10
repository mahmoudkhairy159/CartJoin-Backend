# Tasks: Wallet Module — Implementation

**Input**: Design documents from `/specs/061-wallet/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Checkout Hold/Capture/Release, US2 = Split Payment Support, US3 = Frozen/Closed Wallet Rules, US4 = Refund-to-Wallet Crediting, US5 = Approval-Gated Admin Adjustment, US6 = Reconciliation.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `061-wallet` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Wallet/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Wallet/App/Enums/{WalletAccountStatus,WalletLedgerEntryType,WalletHoldStatus}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `WalletAccount`/`WalletLedgerEntry`/`WalletHold` models

---

## Phase 2: US1 — Checkout Hold, Capture, Release

**Goal**: No concurrent hold request can ever cause total active holds to exceed a wallet's actual balance.

- [ ] T005 [US1] Create `Modules/Wallet/App/Contracts/WalletServiceInterface.php`
- [ ] T006 [US1] Create `Modules/Wallet/App/Repositories/{WalletAccountRepository,WalletHoldRepository}.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Implement `WalletService::hold()`: `DB::transaction()` + `lockForUpdate()` on the `WalletAccount` row, computes available balance (`balance` − `SUM(active holds)`), creates an `active` `WalletHold` only if sufficient
- [ ] T008 [US1] Implement `WalletService::capture()` (active hold → `debit` `WalletLedgerEntry`, marks `captured`) and `release()` (marks `released`, zero ledger effect)
- [ ] T009 [US1] Feature test: two concurrent hold requests whose combined amount exceeds the balance never both succeed; a captured hold debits exactly once; a released hold has zero balance effect, in `Modules/Wallet/tests/Feature/HoldCaptureReleaseTest.php` (depends on T005-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Split Payment Support

**Goal**: A checkout can use partial wallet balance with the remainder charged elsewhere.

- [ ] T010 [US2] Confirm `hold()` accepts an amount less than an order's full total without requiring full coverage (no additional code beyond T007 if designed correctly — verify via test)
- [ ] T011 [US2] Feature test: a hold for less than the order's full total is valid; the remainder is left for another payment method to cover (no assertion on that other method itself, out of scope), in `Modules/Wallet/tests/Feature/HoldCaptureReleaseTest.php` (depends on T007)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Frozen/Closed Wallet Rules

**Goal**: A frozen wallet always accepts credits and always rejects debits/holds.

- [ ] T012 [US3] Implement `WalletService::freeze()`/`close()`; add the frozen/closed check to `hold()`/`adjust()`'s debit path (reject with a specific reason) while leaving `credit()` unaffected
- [ ] T013 [US3] Feature test: a new hold against a frozen wallet is rejected with a specific reason; a credit against a frozen wallet succeeds; an already-active hold placed before freezing still captures/releases normally, in `Modules/Wallet/tests/Feature/FrozenWalletTest.php` (depends on T012)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Refund-to-Wallet Crediting

**Goal**: A refund can fund a user's wallet, traceable to its source.

- [ ] T014 [US4] Create `Modules/Wallet/App/Repositories/WalletLedgerEntryRepository.php`
- [ ] T015 [US4] Implement `WalletService::credit()` — provisions a `WalletAccount` if none exists yet (mirrors `getOrCreateAccount()` patterns elsewhere in this tier), writes a `credit` `WalletLedgerEntry` with polymorphic `source`
- [ ] T016 [US4] Feature test: a credit for a user with no existing account provisions one first; the resulting ledger entry traces back to its source, in `Modules/Wallet/tests/Feature/RefundCreditTest.php` (depends on T014-T015)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Approval-Gated Admin Adjustment

**Goal**: Only specifically-permissioned admins can adjust a wallet, always with a traceable reason.

- [ ] T017 [US5] Implement `WalletService::adjust()` — requires `reason`, writes the ledger entry immediately, attributes the acting admin; logs via standard application logging (no `AuditLog` hard dependency, per Clarifications/research.md R4)
- [ ] T018 [US5] Create `Modules/Wallet/App/Http/Requests/Tenant/Wallet/AdjustWalletRequest.php` with `failedValidation()` override, `reason` required
- [ ] T019 [US5] Feature test: an adjustment without `reason` is rejected (422); a Tenant Admin without the `wallet.adjust` permission is rejected (403); a successful adjustment is attributable, in `Modules/Wallet/tests/Feature/AdjustmentApprovalTest.php` (depends on T017-T018)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Reconciliation

**Goal**: A balance/ledger mismatch is always flagged, never silently hidden.

- [ ] T020 [US6] Implement `WalletService::reconcile()` — compares `balance` to `SUM(wallet_ledger_entries.amount by type)`, returns `false` (flag) on mismatch, never auto-corrects
- [ ] T021 [US6] Create `Modules/Wallet/App/Jobs/{SweepExpiredWalletHoldsJob,ReconcileWalletBalancesJob}.php` (scheduled — sweep expired holds to `released`; run `reconcile()` across all accounts)
- [ ] T022 [US6] Feature test: a deliberately-drifted account is flagged by `reconcile()`, never silently corrected; an expired, still-`active` hold is swept to `released` by the sweeper job, in `Modules/Wallet/tests/Feature/ReconciliationTest.php` (depends on T020-T021)

**Checkpoint**: US6 complete.

---

## Phase 8: RBAC and Surfaces (cross-cutting)

- [ ] T023 Create `Modules/Wallet/config/{acl,tenant_acl}.php` registering the doc's permission keys (`wallet.adjust`, `wallet.freeze`, `wallet.reconcile`); confirm no `vendor_acl.php` is needed (correctly out of scope)
- [ ] T024 Register configs + bind `WalletServiceInterface` in `WalletServiceProvider`
- [ ] T025 Create `Modules/Wallet/App/Http/Controllers/{Admin,Tenant}/WalletController.php` and replace the `User/WalletController` stub with real balance/ledger/hold endpoints; wire `admin-api.php`/`tenant-api.php`/`user-api.php`
- [ ] T026 Create `Modules/Wallet/App/resources/{Admin,Tenant,User}/Wallet/*Resource*.php`
- [ ] T027 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/Wallet/tests/Feature/WalletControllerTest.php` (depends on T023-T026)

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T028 [P] Run `./vendor/bin/pint` against all new `Modules/Wallet` files
- [ ] T029 Run `specs/061-wallet/quickstart.md` scenarios end-to-end
- [ ] T030 Correct `documentation/modules/wallet.md`'s stale "Scaffolded" status banner; note the resolved split-payment/no-user-transfer decisions
- [ ] T031 Correct `specs/SPEC-KIT-BACKLOG.md`'s Wallet row note about depending on GiftCard/Loyalty — confirmed no functional dependency exists, per research.md R5
- [ ] T032 Update `specs/SPEC-KIT-BACKLOG.md` row for `061-wallet` to `issued` once GitHub issues are created; mark the Tier 8 checkpoint complete

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — hold/capture/release underlies everything else.
- **US2 (Phase 3)**: Depends on US1 (verifies existing behavior, minimal new code).
- **US3 (Phase 4)**: Depends on US1 (frozen check applies to the hold path).
- **US4 (Phase 5)**: Independent of US1-US3, can run in parallel.
- **US5 (Phase 6)**: Independent, can run in parallel.
- **US6 (Phase 7)**: Depends on US1/US4/US5 existing (reconciliation reads their ledger effects).
- **RBAC/Surfaces (Phase 8)**: Depends on US1-US6.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (hold/capture/release) — the core: atomic, concurrency-safe balance reservation.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (split payment, mostly a verification pass) → US3 (frozen rules) — validate with quickstart.md scenario 2.
4. US4 (refund credit) → US5 (admin adjustment) → US6 (reconciliation) → RBAC/Surfaces — validate with quickstart.md scenarios 3–4; this closes out Wallet, and Tier 8, end to end.
