# Tasks: Secure Tenant Gift Cards

**Input:** [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md), [contracts](contracts/api-contracts.md)<br>
**Tests:** Required by the specification; do not run without explicit user approval.<br>
**Human boundary:** These tasks are issued for review/implementation. The agent does not run `/speckit.implement` or `/speckit.converge`.

## Phase 1 — Safety and schema setup

- [ ] T001 Document legacy row inventory/quarantine rules in `Modules/GiftCard/Database/migrations/README.md`
- [ ] T002 Create additive secure-identity/lifecycle migration for `gift_cards` in `Modules/GiftCard/Database/migrations/`
- [ ] T003 [P] Create additive immutable-ledger migration for `gift_card_transactions` in `Modules/GiftCard/Database/migrations/`
- [ ] T004 [P] Create `gift_card_reservations` migration in `Modules/GiftCard/Database/migrations/`
- [ ] T005 [P] Create `gift_card_policies` migration in `Modules/GiftCard/Database/migrations/`
- [ ] T006 Create additive tenant/currency/transaction/restoration migration for `order_gift_card_redemptions` in `Modules/GiftCard/Database/migrations/`
- [ ] T007 Create controlled plaintext-code/legacy-type backfill and quarantine command in `Modules/GiftCard/App/Console/Commands/MigrateLegacyGiftCardsCommand.php`
- [ ] T008 Register GiftCard PHPUnit suites in `phpunit.xml`

## Phase 2 — Foundational domain and isolation

- [ ] T009 [P] Create card/type/status/transaction/reservation backed enums in `Modules/GiftCard/App/Enums/`
- [ ] T010 [P] Create money-safe command/result DTOs in `Modules/GiftCard/App/DTOs/`
- [ ] T011 Refactor GiftCard models/casts/relationships/fillable fields in `Modules/GiftCard/App/Models/`
- [ ] T012 Refactor filters to remove secret search and enforce safe fields in `Modules/GiftCard/App/Filters/`
- [ ] T013 [P] Create repository interfaces in `Modules/GiftCard/App/Contracts/`
- [ ] T014 Create tenant-scoped repositories in `Modules/GiftCard/App/Repositories/`
- [ ] T015 Create `GiftCardServiceInterface` and integration contracts in `Modules/GiftCard/App/Contracts/`
- [ ] T016 Create append-only ledger/state-machine foundations in `Modules/GiftCard/App/Services/`
- [ ] T017 Bind interfaces and register config/routes/schedules in `Modules/GiftCard/App/Providers/GiftCardServiceProvider.php`
- [ ] T018 [P] Define admin/tenant ACL catalogs in `Modules/GiftCard/config/acl.php` and `Modules/GiftCard/config/tenant_acl.php`
- [ ] T019 [P] Add factories/builders for all financial states in `Modules/GiftCard/Database/Factories/`

## Phase 3 — User Story 1: Purchase, activation, delivery, claim

- [ ] T020 [P] [US1] Write activation/idempotency/code-redaction tests in `Modules/GiftCard/tests/Feature/PurchasedGiftCardActivationTest.php`
- [ ] T021 [P] [US1] Write tenant claim/ownership tests in `Modules/GiftCard/tests/Feature/GiftCardClaimTest.php`
- [ ] T022 [US1] Implement CSPRNG generation, normalization, digest, masking, and proof throttling in `Modules/GiftCard/App/Services/GiftCardCodeService.php`
- [ ] T023 [US1] Implement pending purchased-card issuance and idempotent activation in `Modules/GiftCard/App/Services/GiftCardIssuanceService.php`
- [ ] T024 [US1] Implement Payment activation listener/event mapping in `Modules/GiftCard/App/Listeners/ActivatePurchasedGiftCard.php`
- [ ] T025 [P] [US1] Implement after-commit delivery job/notification with secret-safe payloads in `Modules/GiftCard/App/Jobs/DeliverGiftCardJob.php`
- [ ] T026 [US1] Implement claim request/controller/resource/routes in `Modules/GiftCard/App/Http/` and `Modules/GiftCard/routes/user-api.php`

## Phase 4 — User Story 2: Apply and reserve at checkout

- [ ] T027 [P] [US2] Write validation/throttling/tenant-isolation tests in `Modules/GiftCard/tests/Feature/GiftCardValidationTest.php`
- [ ] T028 [P] [US2] Write reservation concurrency tests in `Modules/GiftCard/tests/Feature/GiftCardReservationConcurrencyTest.php`
- [ ] T029 [US2] Implement safe validate/preview result in `Modules/GiftCard/App/Services/GiftCardValidationService.php`
- [ ] T030 [US2] Implement atomic multi-card reservation and availability math in `Modules/GiftCard/App/Services/GiftCardReservationService.php`
- [ ] T031 [US2] Implement validate/list/detail requests/resources/controller methods in `Modules/GiftCard/App/Http/`
- [ ] T032 [US2] Replace broad resource routes with explicit customer routes in `Modules/GiftCard/routes/user-api.php`
- [ ] T033 [US2] Integrate Cart safe application references without raw codes in `Modules/Cart/App/Services/`
- [ ] T034 [US2] Integrate Order placement reservation after payable-total calculation in `Modules/Order/App/Services/`

## Phase 5 — User Story 3: Consume, release, expire

- [ ] T035 [P] [US3] Write consume/release/expiry race tests in `Modules/GiftCard/tests/Feature/GiftCardReservationLifecycleTest.php`
- [ ] T036 [US3] Implement idempotent reservation consume and redemption ledger allocation in `Modules/GiftCard/App/Services/GiftCardRedemptionService.php`
- [ ] T037 [US3] Implement idempotent release and stale-reservation expiry in `Modules/GiftCard/App/Services/GiftCardReservationService.php`
- [ ] T038 [US3] Create expiry job and schedule registration in `Modules/GiftCard/App/Jobs/ExpireGiftCardReservationsJob.php`
- [ ] T039 [US3] Wire Order confirmation/failure/cancellation consumers in `Modules/Order/App/Services/`
- [ ] T040 [US3] Wire Payment `system_credit` path for zero external remainder in `Modules/Payment/App/Services/`

## Phase 6 — User Story 4: Refund restoration

- [ ] T041 [P] [US4] Write mixed-tender restoration/idempotency tests in `Modules/GiftCard/tests/Feature/GiftCardRestorationTest.php`
- [ ] T042 [US4] Implement bounded original-instrument restoration in `Modules/GiftCard/App/Services/GiftCardRestorationService.php`
- [ ] T043 [US4] Wire Refund allocation consumer to GiftCard restoration in `Modules/Refund/App/Services/`
- [ ] T044 [US4] Verify generic refund-credit delegation remains Wallet-owned in `Modules/Refund/App/Services/`

## Phase 7 — User Story 5: Administration and policy

- [ ] T045 [P] [US5] Write guard/ACL/wrong-tenant/state tests in `Modules/GiftCard/tests/Feature/GiftCardAdministrationTest.php`
- [ ] T046 [US5] Implement compensatory issuance, suspend/cancel/adjust commands in `Modules/GiftCard/App/Services/`
- [ ] T047 [US5] Implement policy CRUD/snapshot service in `Modules/GiftCard/App/Services/GiftCardPolicyService.php`
- [ ] T048 [P] [US5] Create tenant/admin Form Requests with `failedValidation()` in `Modules/GiftCard/App/Http/Requests/`
- [ ] T049 [P] [US5] Create masked tenant/admin Resources/Collections in `Modules/GiftCard/App/Http/Resources/`
- [ ] T050 [US5] Implement tenant/admin controllers and explicit guarded routes in `Modules/GiftCard/App/Http/Controllers/` and `Modules/GiftCard/routes/`

## Phase 8 — User Story 6: Liability and reconciliation

- [ ] T051 [P] [US6] Write liability/reconciliation/export-security tests in `Modules/GiftCard/tests/Feature/GiftCardLiabilityTest.php`
- [ ] T052 [US6] Implement per-tenant/currency liability and aging queries in `Modules/GiftCard/App/Services/GiftCardLiabilityService.php`
- [ ] T053 [US6] Implement ledger/cache/reservation/redemption reconciliation in `Modules/GiftCard/App/Services/GiftCardReconciliationService.php`
- [ ] T054 [US6] Create queued reconciliation/export jobs in `Modules/GiftCard/App/Jobs/`
- [ ] T055 [US6] Implement masked platform overview/exceptions/security endpoints in `Modules/GiftCard/App/Http/Controllers/Admin/`

## Phase 9 — Polish and cross-cutting verification

- [ ] T056 [P] Add audit/event coverage and ensure all payloads are code-safe in `Modules/GiftCard/App/Events/` and `Modules/GiftCard/App/Listeners/`
- [ ] T057 [P] Add unit tests for code, state, allocation, and ledger invariants in `Modules/GiftCard/tests/Unit/`
- [ ] T058 Review financial indexes/query plans and document findings in `Modules/GiftCard/README.md`
- [ ] T059 Update GiftCard API entries/build scripts in `documentation/postman/`
- [ ] T060 Update operational schedules, queues, recovery, and retention notes in `documentation/modules/gift-card.md`
- [ ] T061 Perform approved static/style/test validation from `specs/059-gift-card/quickstart.md`

## Dependencies and MVP

Phase 1 → Phase 2 → US1. US2 depends on foundations; US3 depends on US2; US4 depends on US3/order allocations. US5 can proceed after Phase 2 in parallel with US2–US4. US6 depends on ledger/reservation schema and can start after US3.

Suggested MVP is US1–US4 plus the minimum US5 policy/authorization needed to issue and operate safely. Liability/reconciliation is required before production release even though it is P2 user-facing scope.

Parallel tasks are marked `[P]`; implementation must still coordinate shared migrations/providers/routes. All 61 tasks follow the required checkbox/ID/story/path format.
