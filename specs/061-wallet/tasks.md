# Tasks: Wallet (Store Credit)

**Input:** Design documents from `/specs/061-wallet/`
**Prerequisites:** `plan.md`, `spec.md`, `research.md`, `data-model.md`,
`contracts/api-contracts.md`
**Status:** Replanned 2026-08-06; supersedes the former T001–T032 / issues
`#974–#1005`
**Tests:** Required by the specification. Write tests before implementation, but
do not execute any test command without explicit user confirmation.

## Format: `[ID] [P?] [Story] Description`

- `[P]` means the task can be worked independently in a different file after its
  phase prerequisites are satisfied.
- `[US1]`–`[US6]` map directly to the user stories in `spec.md`.
- Every task is unchecked because this is a replacement implementation plan.

## Phase 1: Replan and Safety Setup

**Purpose:** Establish the replacement issue boundary and implementation test
structure without changing runtime behavior.

- [X] T001 Record the old `#974–#1005` issue set as superseded and the replacement task count in `specs/SPEC-KIT-BACKLOG.md`
- [X] T002 [P] Update active 061 context in `.specify/feature.json`, `AGENTS.md`, and `CLAUDE.md` while keeping both agent files synchronized
- [X] T003 [P] Create `Modules/Wallet/tests/Feature`, `Modules/Wallet/tests/Integration`, and `Modules/Wallet/tests/Unit` directories with PHPUnit test namespace structure
- [X] T004 Register `Modules/Wallet/tests` as a Wallet testsuite in `phpunit.xml`
- [X] T005 [P] Add strict types to existing Wallet providers, controller, routes, config, migrations, and seeder under `Modules/Wallet/`
- [X] T006 [P] Replace the generated view/resource controller contract with API-only controller placeholders in `Modules/Wallet/App/Http/Controllers/User/WalletController.php`
- [X] T007 [P] Add Wallet English and Arabic translation catalogs in `Modules/Wallet/lang/en/app.php` and `Modules/Wallet/lang/ar/app.php`
- [X] T008 Document migration preflight, rollback limits, and human approval points in `Modules/Wallet/README.md`

---

## Phase 2: Corrective Schema Foundation

**Purpose:** Correct the scaffold without editing original migrations. This phase
blocks every user story.

- [X] T009 Write failing schema assertions for account identity, precision, enum storage, held projection, and retention FKs in `Modules/Wallet/tests/Feature/WalletSchemaTest.php`
- [X] T010 Extend `Modules/Wallet/tests/Feature/WalletSchemaTest.php` with ledger identity/idempotency/immutability and hold lifecycle constraints
- [X] T011 Extend `Modules/Wallet/tests/Feature/WalletSchemaTest.php` with adjustment, order allocation, reconciliation, audit, and export table assertions
- [X] T012 Create reversible account correction migration in `Modules/Wallet/Database/migrations/*_normalize_wallet_accounts_table.php`
- [X] T013 Create reversible ledger correction migration and deterministic legacy balance-chain backfill in `Modules/Wallet/Database/migrations/*_normalize_wallet_ledger_entries_table.php`
- [X] T014 Create reversible hold correction migration and active-held-balance backfill in `Modules/Wallet/Database/migrations/*_normalize_wallet_holds_table.php`
- [X] T015 [P] Create `wallet_adjustment_requests` migration in `Modules/Wallet/Database/migrations/*_create_wallet_adjustment_requests_table.php`
- [X] T016 Create `order_wallet_payments` migration in `Modules/Wallet/Database/migrations/*_create_order_wallet_payments_table.php`
- [X] T017 Create `order_wallet_payment_allocations` migration after T016 in `Modules/Wallet/Database/migrations/*_create_order_wallet_payment_allocations_table.php`
- [X] T018 [P] Create `wallet_reconciliation_cases` migration in `Modules/Wallet/Database/migrations/*_create_wallet_reconciliation_cases_table.php`
- [X] T019 [P] Create append-only `wallet_audit_events` migration in `Modules/Wallet/Database/migrations/*_create_wallet_audit_events_table.php`
- [X] T020 [P] Create `wallet_exports` migration in `Modules/Wallet/Database/migrations/*_create_wallet_exports_table.php`
- [X] T021 Add Refund destination enum column/backfill/index in a reversible `Modules/Refund/Database/migrations/*_add_destination_to_refunds_table.php`
- [X] T022 Add immutable tender breakdown columns/backfill to Order in `Modules/Order/Database/migrations/*_add_tender_totals_to_orders_table.php`
- [X] T023 Review every new `up()`/`down()` dependency and add explicit unsafe-legacy-data preflight failures across the migrations created in T012–T022

**Checkpoint:** Corrected schema exists, is reversible within documented limits,
and preserves financial meaning.

---

## Phase 3: Shared Wallet Domain Foundation

**Purpose:** Add enums, models, repositories, DTOs, contracts, support utilities,
provider bindings, ACL, and audit used by all stories.

- [X] T024 [P] Create account, ledger, hold, adjustment direction/status, order payment, reconciliation type/severity/status, export status, and audit outcome enums with the standard helper set in `Modules/Wallet/App/Enums/`
- [X] T025 [P] Create Refund destination enum with the standard helper set in `Modules/Refund/App/Enums/RefundDestination.php`
- [X] T026 Update `WalletAccount`, `WalletLedgerEntry`, and `WalletHold` casts/fillable/relationships/immutability in `Modules/Wallet/App/Models/`
- [X] T027 [P] Create `WalletAdjustmentRequest`, `OrderWalletPayment`, and `OrderWalletPaymentAllocation` models in `Modules/Wallet/App/Models/`
- [X] T028 [P] Create `WalletReconciliationCase`, `WalletAuditEvent`, and `WalletExport` models in `Modules/Wallet/App/Models/`
- [X] T029 [P] Add/update EloquentFilter classes for all externally listed Wallet entities in `Modules/Wallet/App/Filters/`
- [X] T030 Create reusable manual tenant-scoping helpers in `Modules/Wallet/App/Repositories/Concerns/TenantScopedRepository.php`
- [X] T031 [P] Create concrete account, ledger, and hold repositories extending the project base repository in `Modules/Wallet/App/Repositories/`
- [X] T032 [P] Create concrete adjustment, order payment/allocation, reconciliation, audit, and export repositories in `Modules/Wallet/App/Repositories/`
- [X] T033 [P] Create decimal-string validation/calculation helper in `Modules/Wallet/App/Support/Money.php` using bcmath only
- [X] T034 [P] Create deterministic source-event/idempotency/payload hashing helper in `Modules/Wallet/App/Support/SourceEventKeyBuilder.php`
- [X] T035 [P] Create common Wallet domain exceptions with stable error codes in `Modules/Wallet/App/Exceptions/`
- [X] T036 [P] Create account/ledger command and result DTOs in `Modules/Wallet/App/DTOs/Account/` and `Modules/Wallet/App/DTOs/Ledger/`
- [X] T037 [P] Create checkout preview/reservation/attach/capture/release DTOs in `Modules/Wallet/App/DTOs/Checkout/`
- [X] T038 [P] Create refund, adjustment, lifecycle, reporting, and reconciliation DTOs in `Modules/Wallet/App/DTOs/`
- [X] T039 Create `WalletAccountServiceInterface`, `WalletLedgerServiceInterface`, `WalletCheckoutInterface`, `WalletRefundInterface`, `WalletAdjustmentServiceInterface`, and `WalletReportingServiceInterface` in `Modules/Wallet/App/Contracts/`
- [X] T040 Create append-only `WalletAuditService` and audit event repository writes in `Modules/Wallet/App/Services/WalletAuditService.php`
- [X] T041 Create `Modules/Wallet/config/acl.php` and `Modules/Wallet/config/tenant_acl.php` with the exact permission catalog from `contracts/api-contracts.md`
- [X] T042 Update `Modules/Wallet/App/Providers/WalletServiceProvider.php` to merge configs/translations, bind all interfaces, and register schedules without request-state singletons
- [X] T043 Update `Modules/Wallet/App/Providers/RouteServiceProvider.php` to mount only guarded Admin/Tenant/User v1 APIs and keep vendor routes unmounted/empty
- [X] T044 [P] Add factories for every Wallet entity in `Modules/Wallet/Database/Factories/`
- [X] T045 Update `Modules/Wallet/Database/Seeders/WalletDatabaseSeeder.php` for non-production reference policy/status data only, never monetary balances

**Checkpoint:** Shared domain and tenant-safe persistence are ready; no controller
or integration bypasses service contracts.

---

## Phase 4: User Story 1 — Trustworthy Balance and History (P1)

**Goal:** Customers and authorized staff can read correctly scoped, reproducible
posted/held/available balances and immutable history.

**Independent Test:** Two tenants and users with same currency prove ownership,
404 isolation, one lazy account, balance equation, and paginated semantic history.

### Tests

- [X] T046 [P] [US1] Write account creation, decimal validation, and tenant/currency uniqueness tests in `Modules/Wallet/tests/Unit/WalletAccountServiceTest.php`
- [X] T047 [P] [US1] Write ledger posting, balance-chain, immutable update/delete, replay, and payload-conflict tests in `Modules/Wallet/tests/Unit/WalletLedgerServiceTest.php`
- [X] T048 [P] [US1] Write customer/tenant/platform authorization and wrong-tenant 404 tests in `Modules/Wallet/tests/Feature/WalletTenantIsolationTest.php`
- [X] T049 [P] [US1] Write customer account/history response and filter tests in `Modules/Wallet/tests/Feature/UserWalletAccountTest.php`

### Implementation

- [X] T050 [US1] Implement lazy tenant/user/currency account creation and scoped reads in `Modules/Wallet/App/Services/WalletAccountService.php`
- [X] T051 [US1] Implement the sole row-locked credit/debit/reversal writer with canonical replay/conflict behavior in `Modules/Wallet/App/Services/WalletLedgerService.php`
- [X] T052 [P] [US1] Create User account and ledger API resources/collections in `Modules/Wallet/App/Http/Resources/User/Wallet/`
- [X] T053 [P] [US1] Create Tenant/Admin account and ledger resources/collections in `Modules/Wallet/App/Http/Resources/{Tenant,Admin}/Wallet/`
- [X] T054 [US1] Implement user account index/show/ledger actions through `WalletAccountServiceInterface` in `Modules/Wallet/App/Http/Controllers/User/WalletController.php`
- [X] T055 [US1] Implement tenant account/show/ledger actions in `Modules/Wallet/App/Http/Controllers/Tenant/WalletAccountController.php`
- [X] T056 [US1] Implement platform aggregate/account read adapter in `Modules/Wallet/App/Http/Controllers/Admin/WalletController.php`
- [X] T057 [US1] Define guarded/named account and ledger routes in `Modules/Wallet/routes/user-api.php`, `tenant-api.php`, and `admin-api.php`
- [X] T058 [US1] Add translated success/error messages and masked source descriptions in `Modules/Wallet/lang/en/app.php` and `Modules/Wallet/lang/ar/app.php`

**Checkpoint:** US1 is independently usable without checkout/refund/adjustment.

---

## Phase 5: User Story 2 — Safe Wallet Checkout (P1)

**Goal:** Side-effect-free preview, atomic reserve/replace, exact capture/release,
wallet-only settlement, mixed remainder, and deterministic order allocations.

**Independent Test:** Wallet-only and mixed orders preserve original payable
total, exact tender equation, one capture, and safe failure release.

### Tests

- [X] T059 [P] [US2] Write preview/reserve/replace/release/capture unit tests in `Modules/Wallet/tests/Unit/WalletCheckoutServiceTest.php`
- [X] T060 [P] [US2] Write competing hold, debit-versus-hold, and capture-versus-release/expiry tests in `Modules/Wallet/tests/Integration/WalletConcurrencyTest.php`
- [X] T061 [P] [US2] Write customer preview/apply/remove validation/auth/idempotency tests in `Modules/Wallet/tests/Feature/UserWalletCheckoutTest.php`
- [X] T062 [P] [US2] Write wallet-only `system_credit` and mixed gateway-remainder integration tests in `Modules/Wallet/tests/Integration/WalletOrderCheckoutTest.php`
- [X] T063 [P] [US2] Write multi-line/vendor allocation and deterministic rounding tests in `Modules/Wallet/tests/Unit/OrderWalletAllocationTest.php`
- [X] T064 [P] [US2] Extend Order tests for immutable payable/tender equation and integration-unavailable recovery in `Modules/Order/tests/Feature/CheckoutTest.php`

### Implementation

- [X] T065 [US2] Implement side-effect-free preview and policy checksum in `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T066 [US2] Implement account-first locked reserve/replace and held projection updates in `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T067 [US2] Implement idempotent release/expiry and terminal race predicates in `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T068 [US2] Implement full capture through `WalletLedgerServiceInterface` and captured hold/order payment linkage in `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T069 [US2] Implement deterministic order-item/vendor allocation with final-line remainder absorption in `Modules/Wallet/App/Services/WalletOrderAllocationService.php`
- [X] T070 [P] [US2] Create preview/apply Form Requests with custom failedValidation in `Modules/Wallet/App/Http/Requests/User/Checkout/`
- [X] T071 [P] [US2] Create preview/reservation/capture resources in `Modules/Wallet/App/Http/Resources/User/Wallet/`
- [X] T072 [US2] Add preview/apply/remove actions to `Modules/Wallet/App/Http/Controllers/User/WalletController.php`
- [X] T073 [US2] Add exact user cart Wallet command routes and names in `Modules/Wallet/routes/user-api.php`
- [X] T074 [US2] Extend Order checkout input/DTO to carry trusted Wallet request/idempotency context in `Modules/Order/App/Http/Requests/User/Order/CheckoutRequest.php` and `Modules/Order/App/DTOs/CheckoutData.php`
- [X] T075 [US2] Refactor `Modules/Order/App/Services/CheckoutService.php` to preserve payable total and invoke Wallet after Loyalty/GiftCard but before Payment
- [X] T076 [US2] Update `Modules/Order/App/Models/Order.php` and all Order API resources to expose unambiguous payable, GiftCard, Wallet, and external totals
- [X] T077 [US2] Update `Modules/Payment/App/Services/PaymentService.php` only as needed to initiate the exact positive external due and preserve `system_credit` zero-remainder behavior
- [X] T078 [US2] Update `Modules/Order/App/Services/OrderService.php` to invoke Wallet capture synchronously before committing the confirmed transition
- [X] T079 [US2] Create and register after-commit Wallet release listeners for `OrderCancelled`, `OrderFailed`, and `PaymentFailed` in `Modules/Wallet/App/Listeners/` and `Modules/Wallet/App/Providers/EventServiceProvider.php`
- [X] T080 [US2] Create `ExpireWalletHoldsJob` with bounded tenant-aware chunks in `Modules/Wallet/App/Jobs/ExpireWalletHoldsJob.php`
- [X] T081 [US2] Create Wallet checkout events and payload-safe serialization in `Modules/Wallet/App/Events/`
- [X] T082 [US2] Add checkout recovery-case creation for gateway/capture inconsistent outcomes in `Modules/Wallet/App/Services/WalletCheckoutRecoveryService.php`

**Checkpoint:** US2 supports safe Wallet-only/mixed checkout and failure recovery.

---

## Phase 6: User Story 3 — Correct Refund Credit and Restoration (P1)

**Goal:** Successful Refund events restore original Wallet tender and separately
credit explicitly selected Wallet destinations exactly once.

**Independent Test:** Partial/repeated mixed-tender refunds never exceed original
Wallet allocation or successful Refund authority.

### Tests

- [X] T083 [P] [US3] Write Wallet refund restoration/destination/replay/closed-account unit tests in `Modules/Wallet/tests/Unit/WalletRefundServiceTest.php`
- [X] T084 [P] [US3] Write mixed-tender partial/full multi-line refund integration tests in `Modules/Wallet/tests/Integration/WalletRefundIntegrationTest.php`
- [X] T085 [P] [US3] Extend Refund destination validation and internal-success tests in `Modules/Refund/tests/Feature/TenantRefundTest.php`
- [X] T086 [P] [US3] Write settlement reversal event privacy/allocation tests in `Modules/Wallet/tests/Integration/WalletSettlementAllocationTest.php`

### Implementation

- [X] T087 [US3] Implement original allocation headroom, locked restoration, and destination credit in `Modules/Wallet/App/Services/WalletRefundService.php`
- [X] T088 [US3] Create successful refund DTO mapping from Refund item/order facts in `Modules/Wallet/App/DTOs/Refund/SuccessfulWalletRefundData.php`
- [X] T089 [US3] Create queued after-commit `ApplySuccessfulWalletRefund` listener in `Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php`
- [X] T090 [US3] Register `RefundSucceeded` listener and retry/failure behavior in `Modules/Wallet/App/Providers/EventServiceProvider.php`
- [X] T091 [US3] Update `Modules/Refund/App/Models/Refund.php` and request/resource casts for `RefundDestination`
- [X] T092 [US3] Replace the Wallet unavailable branch with the persisted internal destination flow in `Modules/Refund/App/Services/RefundService.php`
- [X] T093 [US3] Preserve Refund authority and dispatch `RefundSucceeded` for Wallet destination without an external gateway call in `Modules/Refund/App/Services/RefundService.php`
- [X] T094 [US3] Add distinct restoration and destination-credit source-event keys in `Modules/Wallet/App/Support/SourceEventKeyBuilder.php`
- [X] T095 [US3] Publish privacy-safe Wallet refund/allocation reversal events in `Modules/Wallet/App/Events/`
- [ ] T096 [US3] Add SettlementPayout adapter for Wallet allocation/reversal events in `Modules/SettlementPayout/App/Listeners/` and its `EventServiceProvider.php`
- [X] T097 [US3] Add recovery cases for closed/closing targets and exhausted reversal balance in `Modules/Wallet/App/Services/WalletRefundService.php`

**Checkpoint:** US3 handles all successful refund effects idempotently.

---

## Phase 7: User Story 4 — Controlled Manual Adjustments (P2)

**Goal:** Immutable request plus different authorized decider, exact posting, and
durable evidence.

**Independent Test:** Self/wrong-tenant/duplicate/concurrent decisions and held-
balance debit conflicts cannot create unauthorized value.

### Tests

- [X] T098 [P] [US4] Write request/approve/reject/expiry and immutable payload tests in `Modules/Wallet/tests/Unit/WalletAdjustmentServiceTest.php`
- [X] T099 [P] [US4] Write tenant ACL, self-approval, wrong-tenant 404, validation envelope, and concurrent approval tests in `Modules/Wallet/tests/Feature/TenantWalletAdjustmentTest.php`

### Implementation

- [X] T100 [US4] Implement idempotent adjustment request and immutable payload storage in `Modules/Wallet/App/Services/WalletAdjustmentService.php`
- [X] T101 [US4] Implement second-actor approval/rejection and row-locked posting in `Modules/Wallet/App/Services/WalletAdjustmentService.php`
- [X] T102 [P] [US4] Create Store/Approve/Reject Form Requests with custom 422 behavior in `Modules/Wallet/App/Http/Requests/Tenant/Adjustment/`
- [X] T103 [P] [US4] Create Tenant adjustment resources/collection in `Modules/Wallet/App/Http/Resources/Tenant/Adjustment/`
- [X] T104 [US4] Implement adjustment list/request/approve/reject controller actions in `Modules/Wallet/App/Http/Controllers/Tenant/WalletAdjustmentController.php`
- [X] T105 [US4] Add exact adjustment routes/permissions/names in `Modules/Wallet/routes/tenant-api.php`
- [X] T106 [US4] Implement bounded pending-adjustment expiry for the reconciliation job in `Modules/Wallet/App/Services/WalletAdjustmentService.php`
- [X] T107 [US4] Add adjustment requested/approved/rejected/posted/failed audit and domain events in `Modules/Wallet/App/Events/`
- [X] T108 [US4] Queue user/operator notifications after posted/rejected/failed outcomes in `Modules/Wallet/App/Notifications/`

**Checkpoint:** US4 provides maker-checker financial operations.

---

## Phase 8: User Story 5 — Account Controls and Recovery (P2)

**Goal:** Enforce active/frozen/closing/closed behavior without erasing or
stranding value.

**Independent Test:** Every operation in the state matrix has the expected result
and closure cannot hide liability.

### Tests

- [X] T109 [P] [US5] Write account state transition and blocker unit tests in `Modules/Wallet/tests/Unit/WalletAccountLifecycleTest.php`
- [X] T110 [P] [US5] Write Tenant/Platform permission, reason, 404, and audit tests in `Modules/Wallet/tests/Feature/WalletAccountLifecycleTest.php`
- [X] T111 [P] [US5] Extend hold/refund/adjustment tests for the complete account-state operation matrix in `Modules/Wallet/tests/Integration/WalletAccountStateMatrixTest.php`

### Implementation

- [X] T112 [US5] Implement freeze/unfreeze/begin-closing/close transitions and blocker queries in `Modules/Wallet/App/Services/WalletAccountLifecycleService.php`
- [X] T113 [P] [US5] Create Tenant/Admin status command Form Requests in `Modules/Wallet/App/Http/Requests/{Tenant,Admin}/Account/`
- [X] T114 [US5] Add Tenant lifecycle actions to `Modules/Wallet/App/Http/Controllers/Tenant/WalletAccountController.php`
- [X] T115 [US5] Add compliance freeze/unfreeze actions to `Modules/Wallet/App/Http/Controllers/Admin/WalletController.php`
- [X] T116 [US5] Add exact lifecycle routes/permissions/names in `Modules/Wallet/routes/tenant-api.php` and `admin-api.php`
- [X] T117 [US5] Add lifecycle audit/events/notifications and protected note handling in `Modules/Wallet/App/Services/WalletAccountLifecycleService.php`

**Checkpoint:** US5 makes risk controls and closure safe.

---

## Phase 9: User Story 6 — Reconciliation and Liability Oversight (P2)

**Goal:** Detect drift, expose tenant/currency liability, manage cases, and export
without mutating financial authority.

**Independent Test:** Seed every mismatch class and prove stable cases, unchanged
financial rows, accurate liability timestamp, and tenant-safe exports.

### Tests

- [X] T118 [P] [US6] Write ledger/hold/capture/allocation/refund reconciliation unit tests in `Modules/Wallet/tests/Unit/WalletReconciliationServiceTest.php`
- [X] T119 [P] [US6] Write tenant liability and platform aggregate reporting tests in `Modules/Wallet/tests/Feature/WalletReportingTest.php`
- [X] T120 [P] [US6] Write case authorization/workflow/deduplication tests in `Modules/Wallet/tests/Feature/WalletReconciliationCaseTest.php`
- [X] T121 [P] [US6] Write queued export tenant/download/formula-injection tests in `Modules/Wallet/tests/Feature/WalletExportTest.php`
- [X] T122 [P] [US6] Write expiry/reconciliation/liability schedule and idempotent retry tests in `Modules/Wallet/tests/Integration/WalletJobsTest.php`

### Implementation

- [X] T123 [US6] Implement mismatch detection and idempotent case upsert without correction in `Modules/Wallet/App/Services/WalletReconciliationService.php`
- [X] T124 [US6] Implement tenant liability and platform aggregate queries in `Modules/Wallet/App/Services/WalletReportingService.php`
- [X] T125 [P] [US6] Create reconciliation/liability/export resources and collections in `Modules/Wallet/App/Http/Resources/{Tenant,Admin}/`
- [X] T126 [P] [US6] Create export request Form Request with filter whitelist in `Modules/Wallet/App/Http/Requests/Tenant/Export/StoreWalletExportRequest.php`
- [X] T127 [US6] Implement tenant liability/case/export controller actions in `Modules/Wallet/App/Http/Controllers/Tenant/WalletReportingController.php`
- [X] T128 [US6] Implement platform overview/case actions in `Modules/Wallet/App/Http/Controllers/Admin/WalletController.php`
- [X] T129 [US6] Add exact reporting/case/export routes and permissions in `Modules/Wallet/routes/tenant-api.php` and `admin-api.php`
- [X] T130 [US6] Create bounded `ReconcileWalletAccountsJob` in `Modules/Wallet/App/Jobs/ReconcileWalletAccountsJob.php`
- [X] T131 [US6] Create `GenerateWalletLiabilitySnapshotJob` in `Modules/Wallet/App/Jobs/GenerateWalletLiabilitySnapshotJob.php`
- [X] T132 [US6] Create tenant-scoped, formula-safe `GenerateWalletExportJob` in `Modules/Wallet/App/Jobs/GenerateWalletExportJob.php`
- [X] T133 [US6] Register 5-minute expiry, 02:45 reconciliation, and 03:15 liability schedules in `Modules/Wallet/App/Providers/WalletServiceProvider.php`
- [X] T134 [US6] Add case detection/resolution and privileged read/export audit events in `Modules/Wallet/App/Services/`

**Checkpoint:** US6 supports finance operations without hiding drift.

---

## Phase 10: Cross-Cutting Verification and Documentation

**Purpose:** Complete conventions, integrations, security review, and artifacts.

- [ ] T135 [P] Add Wallet route/API examples to `documentation/api-reference.md`
- [ ] T136 [P] Reconcile Wallet rules/dependencies/status in `documentation/business-rules.md`, `documentation/dependency-map.md`, `documentation/ecommerce-roadmap.md`, and `documentation/README.md`
- [ ] T137 [P] Regenerate/update Wallet requests in `documentation/postman/User APIs.postman_collection.json`, `Tenant APIs.postman_collection.json`, and `Admin APIs.postman_collection.json` using existing builders
- [ ] T138 [P] Add Wallet operational metrics/log context and redaction assertions in `Modules/Wallet/tests/Feature/WalletObservabilityTest.php`
- [ ] T139 Review all Wallet and integration Form Requests for custom `failedValidation()` and trusted-field exclusion under `Modules/Wallet/App/Http/Requests/`, `Modules/Order/App/Http/Requests/`, and `Modules/Refund/App/Http/Requests/`
- [ ] T140 Review every Wallet query/job/export/listener for explicit tenant and currency predicates and add missing negative tests in `Modules/Wallet/tests/`
- [ ] T141 Review every Wallet tenant FK for mandated cascade and every non-tenant financial FK/model mutation guard for retention safety in `Modules/Wallet/Database/migrations/` and `Modules/Wallet/App/Models/`
- [ ] T142 Review all idempotency/source-event builders for distinct effect keys and canonical payload conflict behavior in `Modules/Wallet/App/Support/SourceEventKeyBuilder.php`
- [ ] T143 Review Order tender meaning across `Modules/Order/`, `Modules/Payment/`, invoice/report consumers, and update affected resources/docs without recomputing prices
- [ ] T144 Review queued listeners/jobs for `afterCommit`, retry bounds, chunking, tenant identity, and no duplicate financial effects under `Modules/Wallet/App/{Listeners,Jobs}/`
- [ ] T145 Validate every `tasks.md` item against implemented files and record approved deviations in `specs/061-wallet/quickstart.md`
- [ ] T146 Perform the static quickstart review and record results in `specs/061-wallet/quickstart.md` without running tests
- [ ] T147 After explicit user approval only, run the focused Wallet/Order/Refund/Payment PHPUnit and Pint commands from `specs/061-wallet/quickstart.md` and record exact results
- [ ] T148 Reconcile or replace superseded GitHub issues `#974–#1005` through `/speckit.taskstoissues` only after explicit user authorization

---

## Phase 11: Convergence Review Addendum (2026-08-06)

These tasks were appended by the code-to-spec convergence review. They do not
rewrite historical task completion markers; unchecked items remain explicit
release blockers.

- [X] T149 [US1] Make ledger reversals update the account projection, enforce canonical replay payloads, publish after-commit events, and respect held value in `Modules/Wallet/App/Services/WalletLedgerService.php`
- [X] T150 [US2] Add Cart-owned authoritative payable context and remove client-total/fallback trust from Wallet user checkout in `Modules/Cart/App/{Contracts,Services,Providers}/` and `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T151 [US2] Repair hold replacement, policy checksum, source-key replay, expiry, fixed lock ordering, held projection guards, and exact capture/reservation replay in `Modules/Wallet/App/Services/WalletCheckoutService.php`
- [X] T152 [US2] Preserve Order payable/tender totals, attach/capture/release Wallet through its contract, and charge only `external_payment_due` in `Modules/{Order,Payment}/App/`
- [X] T153 [US3] Make partial refund restoration proportional, account/allocation locked, headroom bounded, and recover only domain-state failures in `Modules/Wallet/App/{Services,Listeners,DTOs}/`
- [X] T154 [US4] Enforce adjustment account/currency scope, payload replay, expiry, state matrix, maker-checker, and mandatory request validation in `Modules/Wallet/App/`
- [X] T155 [US5] Add transactional state-machine guards, begin-closing, closure blockers, lifecycle events, and dedicated Form Requests in `Modules/Wallet/App/` and `Modules/Wallet/routes/tenant-api.php`
- [X] T156 [US6] Repair reconciliation dedup/reopen behavior, add stale-hold/capture/allocation/restoration checks, dispatch exports, and enumerate liability tenants from accounts in `Modules/Wallet/App/`
- [X] T157 Harden corrective Wallet migration preflights and rollback/index behavior without editing historical scaffold migrations in `Modules/Wallet/Database/migrations/`
- [X] T158 Add regression coverage for reversal projection/replay and held-balance debit protection in `Modules/Wallet/tests/Unit/WalletLedgerServiceTest.php`
- [X] T159 Reconcile Wallet business/spec/module documentation with the reviewed implementation and owner-controlled validation gate
- [ ] T160 [P] Add the missing concurrency, checkout, refund, adjustment, lifecycle, reconciliation, reporting, jobs, permissions, and export PHPUnit suites claimed by earlier task markers
- [ ] T161 Complete the SettlementPayout allocation/reversal adapter from T096 without persisting customer Wallet identity
- [ ] T162 Run migration up/down and the focused Wallet/Cart/Order/Payment/Refund suites only after explicit owner approval; record exact results in `specs/061-wallet/quickstart.md`
- [ ] T163 Re-converge after T160â€“T162 and mark the feature release-ready only when no severity-1/2 gap remains

---

## Dependencies & Execution Order

### Phase dependencies

```text
Phase 1 Setup
  → Phase 2 Schema
    → Phase 3 Domain Foundation
      ├→ US1 Balance/History
      ├→ US2 Checkout
      │    → US3 Refund
      ├→ US4 Adjustments
      ├→ US5 Lifecycle (uses US1 + foundation; state-matrix integration uses US2/US4)
      └→ US6 Reporting (uses authorities from US1–US5)
        → Phase 10 Cross-Cutting
```

### User story dependencies

- **US1:** Starts after Phase 3; independent read/ledger slice.
- **US2:** Starts after Phase 3 and uses ledger/account authorities from US1
  implementation tasks T050–T051.
- **US3:** Depends on US2 persisted order-wallet allocations and existing Refund.
- **US4:** Starts after Phase 3 and uses ledger/account authorities.
- **US5:** Starts after Phase 3; final matrix validation depends on US2/US4.
- **US6:** Reconciles facts introduced by US1–US5 and is implemented last.

### Parallel opportunities

- Tasks marked `[P]` in the same phase target separate files.
- Schema workflow-table migrations T015/T018/T019/T020 can be authored in
  parallel after their referenced parent fields are fixed.
- Enum, DTO, factory, resource, and test files can be split across contributors.
- US2 and US4 can proceed in parallel after the shared account/ledger services.
- US5 service work can proceed alongside US3, with final state-matrix tests after
  both integrations exist.

## Implementation Strategy

### Minimum safe increment

The smallest safe code increment is Phases 1–4 (schema/foundation + US1). It
delivers an immutable, tenant-safe store-credit ledger and read API but MUST NOT
expose checkout/refund claims until their story phases are complete.

### Customer payment MVP

Complete Phases 1–6 (US1–US3). This is the first increment that may be described
as Wallet payment/refund support.

### Finance-complete MVP

Complete all phases through Phase 10. Adjustment, lifecycle, reconciliation,
liability, audit, and export are not optional for production financial use.

## Task Summary

- Total tasks: **163** (**148** original tasks + **15** convergence tasks)
- Setup/schema/foundation: **45**
- US1: **13** tasks (T046–T058)
- US2: **24** tasks (T059–T082)
- US3: **15** tasks (T083–T097)
- US4: **11** tasks (T098–T108)
- US5: **9** tasks (T109–T117)
- US6: **17** tasks (T118–T134)
- Cross-cutting: **14** tasks (T135–T148)
- Convergence review: **15** tasks (T149–T163; T160–T163 remain release blockers)

All implementation tasks include concrete file paths and all user-story tasks
carry their `[US#]` label.
