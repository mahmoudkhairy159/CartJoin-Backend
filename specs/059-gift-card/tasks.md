# Tasks: GiftCard Module — Implementation

**Input**: Design documents from `/specs/059-gift-card/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Code Generation and Validation, US2 = Atomic Redemption, US3 = Checkout Preview (Cart Integration), US4 = Store Credit Issuance, US5 = Liability Reporting.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `059-gift-card` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/GiftCard/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/GiftCard/App/Enums/{GiftCardType,GiftCardStatus,GiftCardTransactionType}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `GiftCard`/`GiftCardTransaction` models

---

## Phase 2: US1 — Code Generation and Validation

**Goal**: A gift card gets a unique, correctly-formatted code; balance checks are rate-limited and non-enumerable.

- [ ] T005 [US1] Create `Modules/GiftCard/App/Contracts/GiftCardServiceInterface.php`
- [ ] T006 [US1] Create `Modules/GiftCard/App/Repositories/GiftCardRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Implement `GiftCardService::generate()` (`GC-{TENANT_CODE}-{16_CHAR_ALPHANUMERIC}` via `Str::upper(Str::random(16))`, retrying on collision) and `validate()` (active + positive-balance check, requires full code)
- [ ] T008 [US1] Add rate limiting to the balance-check endpoint (5 failed checks per IP per hour → 429) via Laravel's `RateLimiter`
- [ ] T009 [US1] Feature test: unique code format; expired/cancelled cards fail validation with a specific reason; a 6th failed balance check from the same IP within an hour returns 429, in `Modules/GiftCard/tests/Feature/CodeGenerationTest.php` (depends on T005-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Atomic Redemption

**Goal**: No concurrent redemption attempt can ever overdraw a gift card's balance.

- [ ] T010 [US2] Create `Modules/GiftCard/App/Repositories/GiftCardTransactionRepository.php`
- [ ] T011 [US2] Implement `GiftCardService::redeem()`: `DB::transaction()` + `lockForUpdate()` on the `GiftCard` row, `bcmath` decrement capped at the available balance (partial redemption, never negative), writes a `debit` `GiftCardTransaction` + `OrderGiftCardRedemption` row
- [ ] T012 [US2] Feature test: two concurrent redemption requests exceeding the combined balance result in exactly one full success and the other partial/failed, never both succeeding fully; `current_balance` never goes negative, in `Modules/GiftCard/tests/Feature/AtomicRedemptionTest.php` (depends on T010-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Checkout Preview (Cart Integration)

**Goal**: A customer sees an accurate total reduction when applying a gift card to their cart, with no permanent debit until order placement.

- [ ] T013 [US3] Add `giftCardCodes: array` to `Modules/Pricing/App/DTOs/PriceContext.php`
- [ ] T014 [US3] Create `Modules/Pricing/App/Services/Stages/GiftCardStage.php`: for each code, calls `GiftCardServiceInterface::validate()`/`getBalance()`, sums the usable discount (capped at the outstanding total after prior stages), applies via `$quote->withAmounts(...)` — no database write
- [ ] T015 [US3] Register `GiftCardStage` in `Modules/Pricing/App/Services/PriceResolver.php`'s pipeline, positioned after `CouponStage`, before `TaxStage`
- [ ] T016 [US3] Add `POST /cart/gift-cards {code}` / `DELETE /cart/gift-cards/{code}` to Cart's User controller (or a small addition to `CartService` storing applied codes on the `Cart` model) — real implementation, not a stub
- [ ] T017 [US3] Feature test: applying a valid code reduces the cart's quoted `grand_total` by the lesser of balance or outstanding total; zero `GiftCardTransaction` rows exist after preview-only application, in `Modules/Pricing/tests/Feature/GiftCardStageTest.php` (depends on T013-T016)

**Checkpoint**: US3 complete — GiftCard's core MVP story is now testable end-to-end.

---

## Phase 5: US4 — Store Credit Issuance

**Goal**: A Tenant Admin can grant store credit directly; Refund can trigger it once implemented.

- [ ] T018 [US4] Implement `GiftCardService::issueStoreCredit()` — creates/credits a `store_credit`-type `GiftCard`, requires `notes`, attributes the issuing actor
- [ ] T019 [US4] Create `Modules/GiftCard/App/Http/Requests/Tenant/GiftCard/StoreCreditRequest.php` with `failedValidation()` override, `notes` required
- [ ] T020 [US4] Feature test: a manual store-credit grant without `notes` is rejected (422); a valid grant is immediately usable at checkout via `validate()`, in `Modules/GiftCard/tests/Feature/StoreCreditTest.php` (depends on T018-T019)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Liability Reporting

**Goal**: A tenant's outstanding gift card liability is always exactly reproducible.

- [ ] T021 [US5] Implement `GiftCardService::liabilityReport()` (or equivalent on the repository) — `SUM(current_balance) WHERE tenant_id = ? AND status = 'active'`
- [ ] T022 [US5] Add `export()` override to `GiftCardService` (xlsx, matching the `Tax`/other modules' export convention)
- [ ] T023 [US5] Feature test: the reported liability total matches a direct DB sum for the same filter, in `Modules/GiftCard/tests/Feature/LiabilityReportTest.php` (depends on T021)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T024 Create `Modules/GiftCard/config/{acl,tenant_acl}.php` registering the doc's permission keys (`gift_cards.show/create/cancel/grant_store_credit/export`); confirm no `vendor_acl.php` is needed (correctly out of scope)
- [ ] T025 Register configs + bind `GiftCardServiceInterface` in `GiftCardServiceProvider`
- [ ] T026 Create `Modules/GiftCard/App/Http/Controllers/{Admin,Tenant}/GiftCardController.php` and replace the `User/GiftCardController` stub with real balance/store-credit endpoints; wire `admin-api.php`/`tenant-api.php`/`user-api.php`
- [ ] T027 Create `Modules/GiftCard/App/Http/Requests/Tenant/GiftCard/{Store,Cancel}GiftCardRequest.php` with `failedValidation()` overrides
- [ ] T028 Create `Modules/GiftCard/App/resources/{Admin,Tenant,User}/GiftCard/*Resource*.php` (masked `code` in list views per doc's UI risk note)
- [ ] T029 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/GiftCard/tests/Feature/GiftCardControllerTest.php` (depends on T024-T028)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T030 [P] Run `./vendor/bin/pint` against all new `Modules/GiftCard` and `Modules/Pricing` files
- [ ] T031 Run `specs/059-gift-card/quickstart.md` scenarios end-to-end
- [ ] T032 Run `Modules/Pricing/tests/Feature/` in full to confirm the new `GiftCardStage` doesn't regress `CouponStage`/`FlashSaleStage`/`PromotionStage`/`TaxStage`
- [ ] T033 Update `documentation/modules/gift-card.md`'s stale "Scaffolded" status banner; note the resolved admin-issued-only MVP scope decision
- [ ] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `059-gift-card` (formerly planned as `060-gift-card`; renumbered per auto-assignment) to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — code generation/validation underlies redemption.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US1/US2 (preview calls `validate()`/`getBalance()`, not `redeem()`, but needs both to exist for the full contract).
- **US4 (Phase 5)**: Independent of US2/US3, can run in parallel after US1.
- **US5 (Phase 6)**: Independent, can run any time after Setup.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (code generation/validation) → US2 (atomic redemption) — the core: a gift card can be safely validated and redeemed.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (Cart checkout preview) — validate with quickstart.md scenario 3; this makes the module's core MVP story end-to-end testable.
4. US4 (store credit) → US5 (liability reporting) → RBAC/Surfaces — validate with quickstart.md scenarios 4–5; this closes out GiftCard end to end.
