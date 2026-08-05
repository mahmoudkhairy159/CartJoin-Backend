# Tasks: Loyalty Program — Business-Complete Implementation

**Input**: Design documents from `/specs/060-loyalty/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Required by the specification and Constitution Principle VII. Write story tests first and confirm failure before implementation. Do not run tests without user approval.

**Organization**: US1 = earning/balance, US2 = checkout redemption, US3 = refunds/clawback, US4 = program/tiers, US5 = adjustments/risk, US6 = expiry/tiers/notifications, US7 = reporting/reconciliation/exports.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup (Shared Infrastructure)

- [X]NoneT001 Set active Spec Kit feature to `specs/060-loyalty` in `.specify/feature.json` and verify the implementation branch/worktree context without modifying unrelated changes
- [X]NoneT002 Add the Loyalty PHPUnit suite for `Modules/Loyalty/tests` to `phpunit.xml`
- [X]NoneT003 [P] Add base Loyalty configuration for reservation TTL, reminder defaults, batch sizes, rate-limit names, and queue names in `Modules/Loyalty/config/config.php`
- [X]NoneT004 [P] Add English domain/validation/notification strings in `Modules/Loyalty/lang/en/app.php`
- [X]NoneT005 [P] Add Arabic domain/validation/notification strings in `Modules/Loyalty/lang/ar/app.php`

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Establish tenant-safe schema, state vocabulary, repository boundaries, bindings, and legacy migration invariants before any story mutates points.

**⚠️ CRITICAL**: No user story work starts until this phase is complete.

### Foundation tests

- [X]NoneT006 [P] Add schema/constraint/backfill tests for program codes, per-program accounts, immutable version linkage, legacy balance reconciliation, every enum/status column being `TINYINT` with valid values starting at `1`, and every Boolean column being `TINYINT` restricted to `0/1` in `Modules/Loyalty/tests/Feature/LoyaltySchemaMigrationTest.php`
- [X]NoneT007 [P] Add repository tenant-isolation tests proving wrong-tenant lookups return no record across every core entity in `Modules/Loyalty/tests/Feature/LoyaltyRepositoryIsolationTest.php`

### Schema migrations

- [X]NoneT008 Create an additive migration expanding program lifecycle/public identity/currency/timezone, storing lifecycle enums as positive `tinyInteger` values beginning at `1`, storing flags such as `is_default` as `tinyInteger(0|1)`, and replacing global code uniqueness with `(tenant_id, code)` in `Modules/Loyalty/Database/migrations/2026_08_05_000001_expand_loyalty_programs_table.php`
- [X]NoneT009 Create immutable program-version schema with every closed set stored as a positive `tinyInteger` enum and every policy toggle stored as `tinyInteger(0|1)`, then link programs to current versions in `Modules/Loyalty/Database/migrations/2026_08_05_000002_create_loyalty_program_versions_table.php`
- [X]NoneT010 Create tier defense-in-depth/effective-policy fields using positive `tinyInteger` enum values, Boolean `tinyInteger(0|1)` flags, and translated tier schema in `Modules/Loyalty/Database/migrations/2026_08_05_000003_expand_loyalty_tiers_and_create_translations.php`
- [X]NoneT011 Expand accounts with public identity, positive `tinyInteger` status, reserved/qualifying/tier/lock fields and replace uniqueness with `(tenant_id,user_id,loyalty_program_id)` after safe backfill in `Modules/Loyalty/Database/migrations/2026_08_05_000004_expand_loyalty_accounts_table.php`
- [X]NoneT012 Expand the append-only ledger with version, balance-before, idempotency/source, reversal, actor, effective-time, and snapshot fields; replace the native string database enum with the canonical positive `tinyInteger` transaction mapping in `Modules/Loyalty/Database/migrations/2026_08_05_000005_expand_loyalty_transactions_table.php`
- [X]NoneT013 Create point lots, redemption reservations, and lot allocations with positive `tinyInteger` statuses and FIFO/concurrency indexes in `Modules/Loyalty/Database/migrations/2026_08_05_000006_create_loyalty_lots_and_reservations.php`
- [X]NoneT014 Create order redemption and item/vendor allocation tables with positive `tinyInteger` status/closed-set fields and `tinyInteger(0|1)` flags in `Modules/Loyalty/Database/migrations/2026_08_05_000007_create_order_loyalty_redemptions_and_allocations.php`
- [X]NoneT015 Create tier histories and maker-checker adjustment requests with positive `tinyInteger` metric/reason/policy/status values and `tinyInteger(0|1)` flags in `Modules/Loyalty/Database/migrations/2026_08_05_000008_create_loyalty_tier_histories_and_adjustments.php`
- [X]NoneT016 Create export, risk alert, durable audit, and notification-deduplication tables with all persisted closed sets as positive `tinyInteger` enums and all Boolean flags as `tinyInteger(0|1)` in `Modules/Loyalty/Database/migrations/2026_08_05_000009_create_loyalty_operations_tables.php`
- [X]NoneT017 Implement idempotent legacy program/version/account/ledger/opening-lot backfill with mismatch alerts in `Modules/Loyalty/Database/migrations/2026_08_05_000010_backfill_loyalty_financial_invariants.php`

### Enums, models, repositories, and bindings

- [X]NoneT018 [P] Create integer-backed lifecycle and policy enums using contiguous positive values beginning at `1` plus the standard helper set in `Modules/Loyalty/App/Enums/LoyaltyProgramStatus.php`, `Modules/Loyalty/App/Enums/LoyaltyProgramVersionStatus.php`, `Modules/Loyalty/App/Enums/LoyaltyAccountStatus.php`, and `Modules/Loyalty/App/Enums/LoyaltyQualificationMetric.php`
- [X]NoneT019 [P] Create integer-backed financial/workflow enums using contiguous positive values beginning at `1` plus the standard helper set in `Modules/Loyalty/App/Enums/LoyaltyTransactionType.php`, `Modules/Loyalty/App/Enums/LoyaltyLotStatus.php`, `Modules/Loyalty/App/Enums/LoyaltyReservationStatus.php`, `Modules/Loyalty/App/Enums/LoyaltyAdjustmentStatus.php`, and `Modules/Loyalty/App/Enums/LoyaltyRiskAlertStatus.php`
- [X]NoneT020 Expand existing program/tier/account/transaction models with strict integer-backed enum casts, PHP Boolean casts over persisted `tinyInteger(0|1)` fields, relationships, fillable protection, and immutable guards in `Modules/Loyalty/App/Models/LoyaltyProgram.php`, `Modules/Loyalty/App/Models/LoyaltyTier.php`, `Modules/Loyalty/App/Models/LoyaltyAccount.php`, and `Modules/Loyalty/App/Models/LoyaltyTransaction.php`
- [X]NoneT021 [P] Create core financial models in `Modules/Loyalty/App/Models/LoyaltyProgramVersion.php`, `Modules/Loyalty/App/Models/LoyaltyTierTranslation.php`, `Modules/Loyalty/App/Models/LoyaltyPointLot.php`, `Modules/Loyalty/App/Models/LoyaltyRedemptionReservation.php`, and `Modules/Loyalty/App/Models/LoyaltyReservationAllocation.php`
- [X]NoneT022 [P] Create allocation/governance models in `Modules/Loyalty/App/Models/OrderLoyaltyRedemption.php`, `Modules/Loyalty/App/Models/OrderLoyaltyRedemptionAllocation.php`, `Modules/Loyalty/App/Models/LoyaltyTierHistory.php`, `Modules/Loyalty/App/Models/LoyaltyAdjustmentRequest.php`, `Modules/Loyalty/App/Models/LoyaltyExport.php`, `Modules/Loyalty/App/Models/LoyaltyRiskAlert.php`, and `Modules/Loyalty/App/Models/LoyaltyAuditEvent.php`
- [X]NoneT023 Create reusable repository tenant scoping with tenant-first query/find helpers in `Modules/Loyalty/App/Repositories/Concerns/TenantScopedRepository.php`
- [X]NoneT024 [P] Create repository interfaces for all aggregate roots in `Modules/Loyalty/App/Contracts/LoyaltyProgramRepositoryInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyAccountRepositoryInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyLedgerRepositoryInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyReservationRepositoryInterface.php`, and `Modules/Loyalty/App/Contracts/LoyaltyOperationsRepositoryInterface.php`
- [X]NoneT025 Implement tenant-scoped repositories extending the project repository base in `Modules/Loyalty/App/Repositories/LoyaltyProgramRepository.php`, `Modules/Loyalty/App/Repositories/LoyaltyAccountRepository.php`, `Modules/Loyalty/App/Repositories/LoyaltyLedgerRepository.php`, `Modules/Loyalty/App/Repositories/LoyaltyReservationRepository.php`, and `Modules/Loyalty/App/Repositories/LoyaltyOperationsRepository.php`
- [X]NoneT026 [P] Create producer-owned integration contracts, controller-facing program/account/adjustment/report service interfaces, and immutable DTOs in `Modules/Loyalty/App/Contracts/LoyaltyCheckoutInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyEarningInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyRefundInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyAllocationInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyProgramServiceInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyAccountServiceInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyAdjustmentServiceInterface.php`, `Modules/Loyalty/App/Contracts/LoyaltyReportingServiceInterface.php`, and `Modules/Loyalty/App/DTOs/`
- [X]NoneT027 Register configs, repository/service contracts, model observers/immutability guards, events, schedules, and routes in `Modules/Loyalty/App/Providers/LoyaltyServiceProvider.php`, `Modules/Loyalty/App/Providers/EventServiceProvider.php`, and `Modules/Loyalty/App/Providers/RouteServiceProvider.php`

**Checkpoint**: Schema and tenant-safe service boundaries are ready.

---

## Phase 3: User Story 1 — Safe Customer Earning and Balance (Priority: P1) 🎯 MVP

**Goal**: Delivery-triggered, idempotent, reproducible earning with own-account visibility.

**Independent Test**: Deliver eligible items, replay events, and inspect accounts across tenants; only one versioned credit/lot per eligible item exists in the correct tenant.

### Tests for User Story 1

- [X]NoneT028 [P] [US1] Add ledger/account invariant unit tests for signed entries, balance-before/after, debt offset, lot creation, and duplicate keys in `Modules/Loyalty/tests/Unit/LoyaltyLedgerServiceTest.php`
- [X]NoneT029 [P] [US1] Add delivered-item earning/rounding/exclusion/first-order/idempotency tests in `Modules/Loyalty/tests/Feature/LoyaltyEarningTest.php`
- [X]NoneT030 [P] [US1] Add User account/history ownership, tenant-404, pagination, and expiring-summary contract tests in `Modules/Loyalty/tests/Feature/UserLoyaltyAccountApiTest.php`

### Implementation for User Story 1

- [X]NoneT031 [P] [US1] Create renderable eligibility/state/idempotency exceptions in `Modules/Loyalty/App/Exceptions/LoyaltyException.php`, `Modules/Loyalty/App/Exceptions/LoyaltyIneligibleException.php`, `Modules/Loyalty/App/Exceptions/LoyaltyStateConflictException.php`, and `Modules/Loyalty/App/Exceptions/IdempotencyConflictException.php`
- [X]NoneT032 [US1] Implement the sole transactional ledger posting/compensation and projection reconciliation writer in `Modules/Loyalty/App/Services/LoyaltyLedgerService.php`
- [X]NoneT033 [US1] Implement lazy idempotent enrollment, own/tenant account retrieval, status checks, and projection reads in `Modules/Loyalty/App/Services/LoyaltyAccountService.php`
- [X]NoneT034 [US1] Implement versioned qualifying-spend, rational ratio, multiplier, floor rounding, exclusions, and first-order eligibility in `Modules/Loyalty/App/Services/LoyaltyEarningService.php`
- [X]NoneT035 [US1] Consume `OrderDelivered` after commit with explicit tenant/source keys and per-item allocation in `Modules/Loyalty/App/Listeners/AwardDeliveredOrderLoyalty.php`
- [X]NoneT036 [P] [US1] Create account/transaction/expiring-points resources and collections in `Modules/Loyalty/App/Http/Resources/User/LoyaltyAccountResource.php`, `Modules/Loyalty/App/Http/Resources/User/LoyaltyTransactionResource.php`, `Modules/Loyalty/App/Http/Resources/User/LoyaltyTransactionCollection.php`, and `Modules/Loyalty/App/Http/Resources/User/ExpiringPointsResource.php`
- [X]NoneT037 [US1] Replace the placeholder controller with account/history/expiring endpoints using services and `ApiResponseTrait` in `Modules/Loyalty/App/Http/Controllers/User/LoyaltyController.php`
- [X]NoneT038 [US1] Replace the placeholder resource route with named guarded User loyalty routes in `Modules/Loyalty/routes/user-api.php`

**Checkpoint**: Earning and account views work independently; this is the smallest financial MVP.

---

## Phase 4: User Story 2 — Atomic Checkout Redemption (Priority: P1)

**Goal**: Side-effect-free preview, lot-backed reservation, exact terminal consumption/release, and order/item/vendor allocations.

**Independent Test**: Concurrent 800-point attempts against 1,000 points never exceed availability; confirmation consumes once and failure/removal releases once.

### Tests for User Story 2

- [X]NoneT039 [P] [US2] Add preview validation tests for ownership, currency, status, minimum, increment, cap, exclusions, policy checksum, and no side effects in `Modules/Loyalty/tests/Feature/LoyaltyRedemptionPreviewTest.php`
- [X]NoneT040 [P] [US2] Add reservation FIFO/idempotency/terminal-state tests in `Modules/Loyalty/tests/Feature/LoyaltyReservationLifecycleTest.php`
- [X] T041 [P] [US2] Add MySQL-tagged simultaneous-reservation and expiry-vs-confirmation scenarios with SQLite-safe invariant coverage in `Modules/Loyalty/tests/Feature/LoyaltyReservationConcurrencyTest.php`
- [X]NoneT042 [P] [US2] Add Cart User API apply/remove and authoritative-total integration tests in `Modules/Cart/tests/Feature/CartLoyaltyRedemptionTest.php`

### Implementation for User Story 2

- [X]NoneT043 [US2] Implement eligibility/preview calculation returning authorized adjustment, cap reason, expiry impact, checksum, and payable remainder in `Modules/Loyalty/App/Services/LoyaltyEligibilityService.php`
- [X]NoneT044 [US2] Implement deterministic FIFO lot selection/allocation and restoration helpers in `Modules/Loyalty/App/Services/LoyaltyLotAllocationService.php`
- [X]NoneT045 [US2] Implement atomic reserve/update/release/expire/consume with account-then-lot locking and one terminal transition in `Modules/Loyalty/App/Services/LoyaltyRedemptionService.php`
- [X]NoneT046 [US2] Implement deterministic cart item/vendor monetary/points allocation with stable remainder distribution in `Modules/Loyalty/App/Services/LoyaltyRedemptionAllocationService.php`
- [X]NoneT047 [P] [US2] Add preview/apply Form Requests with tenant/user/cart-derived context and mandatory `failedValidation()` in `Modules/Cart/App/Http/Requests/User/Cart/PreviewLoyaltyRedemptionRequest.php` and `Modules/Cart/App/Http/Requests/User/Cart/ApplyLoyaltyRedemptionRequest.php`
- [X]NoneT048 [US2] Add `previewLoyalty`, `applyLoyalty`, and `removeLoyalty` contract methods to `Modules/Cart/App/Contracts/CartServiceInterface.php`
- [X]NoneT049 [US2] Consume `LoyaltyCheckoutInterface` with authoritative cart totals/items and recalculate the cart adjustment in `Modules/Cart/App/Services/CartService.php`
- [X]NoneT050 [US2] Add User cart endpoints/resources for preview/apply/remove in `Modules/Cart/App/Http/Controllers/User/CartController.php`, `Modules/Cart/App/Http/Resources/User/Cart/CartResource.php`, and `Modules/Cart/routes/user-api.php`
- [X]NoneT051 [US2] Consume/release reservations from Order confirmation/failure/cancellation through the producer contract after commit in `Modules/Order/App/Listeners/ConsumeLoyaltyReservation.php`, `Modules/Order/App/Listeners/ReleaseLoyaltyReservation.php`, and `Modules/Order/App/Providers/EventServiceProvider.php`

**Checkpoint**: Checkout redemption is independently usable and concurrency-safe.

---

## Phase 5: User Story 3 — Deterministic Cancellations and Refunds (Priority: P1)

**Goal**: Item-level redemption restoration, earn clawback, bounded negatives, and settlement allocation consistency.

**Independent Test**: Partially refund one item in a multi-vendor order after spending earned points; only its shares compensate, debt policy applies, and replay is a no-op.

### Tests for User Story 3

- [X]NoneT052 [P] [US3] Add proportional item/vendor allocation and deterministic rounding unit tests in `Modules/Loyalty/tests/Unit/LoyaltyRefundAllocationTest.php`
- [X] T053 [P] [US3] Add successful partial/full refund, duplicate event, restoration expiry, and refund-after-spend tests in `Modules/Loyalty/tests/Feature/LoyaltyRefundClawbackTest.php`
- [X] T054 [P] [US3] Add Refund event dispatch regression coverage in `Modules/Refund/tests/Feature/RefundLoyaltyIntegrationTest.php`

### Implementation for User Story 3

- [X]NoneT055 [US3] Add a serializable tenant/item-allocation `RefundSucceeded` producer event in `Modules/Refund/App/Events/RefundSucceeded.php`
- [X]NoneT056 [US3] Dispatch `RefundSucceeded` only after a financially successful refund transaction commits in `Modules/Refund/App/Services/RefundService.php`
- [X]NoneT057 [US3] Implement proportional redemption restoration, earned-point reversal, original-expiry/grace handling, duplicate protection, and bounded negative debt in `Modules/Loyalty/App/Services/LoyaltyRefundService.php`
- [X]NoneT058 [US3] Consume successful refunds asynchronously with explicit tenant and source keys in `Modules/Loyalty/App/Listeners/ApplyRefundLoyaltyCompensation.php` and register it in `Modules/Loyalty/App/Providers/EventServiceProvider.php`
- [X]NoneT059 [US3] Publish tenant-funded item/vendor allocation and reversal events/results in `Modules/Loyalty/App/Events/LoyaltyAllocationRecorded.php` and `Modules/Loyalty/App/Services/LoyaltyRedemptionAllocationService.php`
- [X]NoneT060 [US3] Expose read-only allocation consumption through `LoyaltyAllocationInterface` without direct model access in `Modules/Loyalty/App/Services/LoyaltyAllocationService.php`

**Checkpoint**: Refund and settlement-facing loyalty value remain exactly reversible.

---

## Phase 6: User Story 4 — Governed Program and Tiers (Priority: P2)

**Goal**: Effective-dated program versions, lifecycle/wind-down, translated monotonic tiers, Admin/Tenant governance APIs, and ACL.

**Independent Test**: Activate two versions over time and prove historical immutability; reject overlapping tiers and hard deletion with history.

### Tests for User Story 4

- [X]NoneT061 [P] [US4] Add program version lifecycle/effective-date/one-default/currency/wind-down tests in `Modules/Loyalty/tests/Feature/LoyaltyProgramGovernanceTest.php`
- [X]NoneT062 [P] [US4] Add tier translation/monotonic/effective-date/deactivation tests in `Modules/Loyalty/tests/Feature/LoyaltyTierGovernanceTest.php`
- [X] T063 [P] [US4] Add Admin/Tenant guard, permission, wrong-tenant 404, and validation-envelope tests in `Modules/Loyalty/tests/Feature/LoyaltyGovernanceApiTest.php`

### Implementation for User Story 4

- [X]NoneT064 [US4] Implement draft/version checksum/approval/activation/pause/resume/wind-down/deactivation rules in `Modules/Loyalty/App/Services/LoyaltyProgramService.php`
- [X]NoneT065 [US4] Implement translated tier CRUD, monotonic thresholds, effective dating, and safe deactivation in `Modules/Loyalty/App/Services/LoyaltyTierService.php`
- [X]NoneT066 [P] [US4] Add Tenant program/version/tier Form Requests with scoped relationship rules and `failedValidation()` in `Modules/Loyalty/App/Http/Requests/Tenant/Program/` and `Modules/Loyalty/App/Http/Requests/Tenant/Tier/`
- [X]NoneT067 [P] [US4] Add Tenant program/version/tier resources and collections in `Modules/Loyalty/App/Http/Resources/Tenant/Program/` and `Modules/Loyalty/App/Http/Resources/Tenant/Tier/`
- [X]NoneT068 [US4] Implement Tenant program/version/tier controllers with service-only dependencies and `ApiResponseTrait` in `Modules/Loyalty/App/Http/Controllers/Tenant/LoyaltyProgramController.php`, `Modules/Loyalty/App/Http/Controllers/Tenant/LoyaltyProgramVersionController.php`, and `Modules/Loyalty/App/Http/Controllers/Tenant/LoyaltyTierController.php`
- [X]NoneT069 [US4] Define Admin/Tenant permission catalogs in `Modules/Loyalty/config/acl.php` and `Modules/Loyalty/config/tenant_acl.php`
- [X]NoneT070 [US4] Add named guarded/permissioned Admin and Tenant governance routes in `Modules/Loyalty/routes/admin-api.php` and `Modules/Loyalty/routes/tenant-api.php`

**Checkpoint**: Program policy can evolve without rewriting history.

---

## Phase 7: User Story 5 — Controlled Adjustments and Account Risk (Priority: P2)

**Goal**: Status controls, idempotent adjustments, maker-checker/step-up enforcement, durable audit, and restricted risk signals.

**Independent Test**: A large adjustment cannot self-approve and posts once only after a distinct authorized checker; suspension blocks financial activity but preserves history.

### Tests for User Story 5

- [X]NoneT071 [P] [US5] Add below/above-threshold adjustment, self-approval, negative floor, step-up, and idempotency tests in `Modules/Loyalty/tests/Feature/LoyaltyAdjustmentTest.php`
- [X] T072 [P] [US5] Add account suspend/resume, financial-block, audit reconstruction, and risk-visibility tests in `Modules/Loyalty/tests/Feature/LoyaltyAccountRiskTest.php`

### Implementation for User Story 5

- [X]NoneT073 [US5] Implement maker-checker adjustment submission/approval/rejection/posting and expiry policy in `Modules/Loyalty/App/Services/LoyaltyAdjustmentService.php`
- [X]NoneT074 [US5] Implement account suspend/resume/close guards and restricted risk alert creation/workflow in `Modules/Loyalty/App/Services/LoyaltyRiskService.php`
- [X] T075 [US5] Implement append-only privileged audit recording with correlation/safe before-after metadata in `Modules/Loyalty/App/Services/LoyaltyAuditService.php`
- [X]NoneT076 [P] [US5] Add account/adjustment Requests and resources in `Modules/Loyalty/App/Http/Requests/Tenant/Account/`, `Modules/Loyalty/App/Http/Requests/Tenant/Adjustment/`, and `Modules/Loyalty/App/Http/Resources/Tenant/Account/`
- [X]NoneT077 [US5] Implement Tenant account/adjustment controllers in `Modules/Loyalty/App/Http/Controllers/Tenant/LoyaltyAccountController.php` and `Modules/Loyalty/App/Http/Controllers/Tenant/LoyaltyAdjustmentController.php`
- [X]NoneT078 [US5] Add account/status/adjustment approval routes with separate permissions and rate limits in `Modules/Loyalty/routes/tenant-api.php`

**Checkpoint**: Privileged value changes are governed and auditable.

---

## Phase 8: User Story 6 — Expiry, Tiers, and Customer Communication (Priority: P2)

**Goal**: Tenant-timezone lot expiry, reminders, tier reconciliation/history, queued deduplicated notifications, and safe scheduling.

**Independent Test**: Run all jobs twice over partial/reserved lots and threshold changes; values and notices occur exactly once and tier history is correct.

### Tests for User Story 6

- [X]NoneT079 [P] [US6] Add lot expiry/reservation protection/tenant-timezone/restoration-grace tests in `Modules/Loyalty/tests/Feature/LoyaltyExpiryTest.php`
- [X]NoneT080 [P] [US6] Add tier upgrade/downgrade/grace/redeem-does-not-downgrade/reconciliation tests in `Modules/Loyalty/tests/Feature/LoyaltyTierEvaluationTest.php`
- [X] T081 [P] [US6] Add notification source/template deduplication, reminder offsets, consent category, and safe-payload tests in `Modules/Loyalty/tests/Feature/LoyaltyNotificationTest.php`

### Implementation for User Story 6

- [X]NoneT082 [US6] Implement idempotent chunked lot expiry and reservation expiry in `Modules/Loyalty/App/Services/LoyaltyExpiryService.php`
- [X]NoneT083 [US6] Implement versioned qualification evaluation, grace periods, and append-only history in `Modules/Loyalty/App/Services/LoyaltyTierEvaluationService.php`
- [X]NoneT084 [US6] Implement transactional notification selection/deduplication and safe queued payloads in `Modules/Loyalty/App/Services/LoyaltyNotificationService.php` and `Modules/Loyalty/App/Notifications/`
- [X]NoneT085 [P] [US6] Create bounded idempotent jobs in `Modules/Loyalty/App/Jobs/ExpireLoyaltyReservationsJob.php`, `Modules/Loyalty/App/Jobs/ExpireLoyaltyPointsJob.php`, `Modules/Loyalty/App/Jobs/NotifyExpiringPointsJob.php`, `Modules/Loyalty/App/Jobs/RecalculateLoyaltyTiersJob.php`, and `Modules/Loyalty/App/Jobs/ReconcileLoyaltyBalancesJob.php`
- [X]NoneT086 [US6] Register tenant-timezone schedules, named queues, overlap prevention, and explicit tenant dispatch in `Modules/Loyalty/App/Providers/LoyaltyServiceProvider.php`
- [X]NoneT087 [US6] Publish safe domain events for earn/reserve/redeem/restore/reverse/expire/tier/suspension transitions in `Modules/Loyalty/App/Events/`

**Checkpoint**: Expiry and tier/customer communication are deterministic and recoverable.

---

## Phase 9: User Story 7 — Reconciliation, Liability, and Exports (Priority: P3)

**Goal**: Finance reports, zero-difference reconciliation, safe queued exports, and platform operational oversight.

**Independent Test**: Reports reconcile at a fixed cut-off, a deliberate mismatch alerts without rewriting history, and a cross-tenant/formula-injection export attempt is safe.

### Tests for User Story 7

- [X]NoneT088 [P] [US7] Add liability/aging/engagement report reconciliation and tenant-scope tests in `Modules/Loyalty/tests/Feature/LoyaltyReportingTest.php`
- [X]NoneT089 [P] [US7] Add mismatch/no-auto-rewrite and platform aggregate permission tests in `Modules/Loyalty/tests/Feature/LoyaltyReconciliationTest.php`
- [X]NoneT090 [P] [US7] Add queued export authorization-at-request/download, expiry, storage isolation, and formula-injection tests in `Modules/Loyalty/tests/Feature/LoyaltyExportTest.php`

### Implementation for User Story 7

- [X]NoneT091 [US7] Implement fixed-cutoff liability, aging, engagement, negative-account, and adjustment aggregates in `Modules/Loyalty/App/Services/LoyaltyLiabilityService.php`
- [X]NoneT092 [US7] Implement account/ledger/lot/reservation reconciliation and mismatch alerts without mutation in `Modules/Loyalty/App/Services/LoyaltyReconciliationService.php`
- [X]NoneT093 [US7] Implement queued export request/generation/download metadata, formula neutralization, tenant paths, and expiry in `Modules/Loyalty/App/Services/LoyaltyExportService.php` and `Modules/Loyalty/App/Jobs/GenerateLoyaltyExportJob.php`
- [X]NoneT094 [P] [US7] Add Tenant/Admin report/export resources in `Modules/Loyalty/App/Http/Resources/Tenant/Report/` and `Modules/Loyalty/App/Http/Resources/Admin/`
- [X]NoneT095 [US7] Implement Tenant liability/report/reconciliation/export controllers and Platform overview/reconciliation/risk controllers in `Modules/Loyalty/App/Http/Controllers/Tenant/` and `Modules/Loyalty/App/Http/Controllers/Admin/LoyaltyController.php`
- [X]NoneT096 [US7] Add guarded report/export/platform routes and permissions in `Modules/Loyalty/routes/tenant-api.php`, `Modules/Loyalty/routes/admin-api.php`, `Modules/Loyalty/config/tenant_acl.php`, and `Modules/Loyalty/config/acl.php`

**Checkpoint**: Finance and operations can reconcile and report without mutating financial history.

---

## Phase 10: Polish & Cross-Cutting Concerns

- [X]NoneT097 [P] Add standard eloquent filters for versions, accounts, transactions, adjustments, exports, and risk alerts in `Modules/Loyalty/App/Filters/`
- [X]NoneT098 [P] Add factories/seeders using canonical positive integer enum values and explicit `0/1` Boolean flag values for programs, versions, tiers, accounts, lots, reservations, refunds, and adjustments in `Modules/Loyalty/Database/Factories/` and `Modules/Loyalty/Database/Seeders/LoyaltyDatabaseSeeder.php`
- [X] T099 Add endpoint rate limiters, tenant-keyed metrics/log context, sensitive metadata redaction, and public-ID binding in `Modules/Loyalty/App/Providers/LoyaltyServiceProvider.php` and `Modules/Loyalty/App/Providers/RouteServiceProvider.php`
- [ ] T100 Add abuse/security/performance regression tests for cache/lock key isolation, rate-limit bypass, internal-rule leakage, sensitive logs, malformed public IDs, rejecting enum value `0`/unknown enum values, rejecting Boolean values outside `0/1`, bounded query counts, and ordinary-request latency budgets in `Modules/Loyalty/tests/Feature/LoyaltySecurityTest.php` and `Modules/Loyalty/tests/Feature/LoyaltyPerformanceTest.php`
- [ ] T101 Verify every new PHP file uses strict types and project conventions, then run targeted Pint checks on `Modules/Loyalty`, `Modules/Cart`, `Modules/Order`, and `Modules/Refund` only after user approval
- [ ] T102 Execute the targeted PHPUnit commands and MySQL concurrency scenario from `specs/060-loyalty/quickstart.md` only after user approval
- [ ] T103 Execute all end-to-end validation scenarios in `specs/060-loyalty/quickstart.md` and record any deviations in that file only after user approval
- [X] T104 Update the implemented behavior, schema, lifecycle, APIs, jobs, events, and legacy contradiction in `documentation/modules/loyalty.md`
- [X] T105 Update Loyalty status/issue mapping after issue reconciliation in `documentation/README.md`, `documentation/api-reference.md`, `documentation/database.md`, and `specs/SPEC-KIT-BACKLOG.md`

---

## Dependencies & Execution Order

### Phase dependencies

- **Setup → Foundational**: sequential; Foundational blocks all story work.
- **US1** depends only on Foundational and is the smallest independently useful earning/balance slice.
- **US2** depends on Foundational and account/ledger primitives from US1.
- **US3** depends on US1 ledger/earning and US2 persisted redemption allocations.
- **US4** depends on Foundational and can proceed alongside late US1/US2 work once version contracts are stable.
- **US5** depends on US1 ledger/account and US4 policy/ACL.
- **US6** depends on US1 lots/earning and US4 tiers/versions; reservation expiry also uses US2.
- **US7** depends on all financial entities; export plumbing can begin after Foundational.
- **Polish** follows all selected stories.

### User story graph

```text
Foundation
├── US1 Earning/Balance ──┬── US2 Redemption ── US3 Refunds
│                         ├── US5 Adjustments
│                         └── US6 Expiry/Tiers
└── US4 Program/Tiers ────┘

US1 + US2 + US3 + US4 + US5 + US6 → US7 Reporting/Operations → Polish
```

### Parallel opportunities

- T003–T005, T006–T007, T018–T019, T021–T022, and T024/T026 are file-independent after their immediate prerequisites.
- Within each story, test files marked `[P]` can be authored together before implementation.
- After Foundation, US4 governance can progress in parallel with US1 financial primitives; US7 export metadata/jobs can begin once its schema exists, but report semantics wait for all financial flows.
- Do not parallelize transactions that edit the same service/provider/route file.

## Parallel Example: User Story 2

```text
Task T039: preview contract tests
Task T040: reservation lifecycle tests
Task T041: concurrency tests
Task T042: Cart integration tests
```

After those fail as expected, T043 and T044 can proceed in separate files; T045 then composes them before Cart/Order integration T048–T051.

## Implementation Strategy

### MVP first

1. Complete Setup and Foundational migration safety.
2. Complete US1 to establish a trustworthy account, ledger, lots, and delivery earning.
3. Complete US2 to make redemption safe and useful at checkout.
4. Complete US3 so refunds cannot corrupt liability.
5. Stop and validate the critical marketplace scenario before enabling the program for tenants.

### Incremental delivery

1. Financial core: US1 + US2 + US3.
2. Tenant governance: US4 + US5.
3. Lifecycle automation: US6.
4. Finance/operations: US7.
5. Security/observability/docs: Polish.

## Notes

- All 105 tasks use the required checkbox/ID/path format; story tasks carry `[US#]`.
- Tests must be written first for each story and may only be run with explicit user approval.
- Existing GitHub issues #940–#973 describe the superseded 34-task plan and must not be treated as implementation-ready until reconciled with this task set.
- `/speckit.implement` and `/speckit.converge` remain out of scope unless explicitly requested for Loyalty.
