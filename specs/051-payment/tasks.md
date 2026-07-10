# Tasks: Payment Module — Implementation

**Input**: Design documents from `/specs/051-payment/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module handling money and an external trust boundary; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Gateway Configuration, US2 = PaymentInitiatorInterface Binding, US3 = Webhook-Driven State Transitions, US4 = Idempotent Webhook Processing, US5 = Currency Validation, US6 = RBAC and Surfaces.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `051-payment` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Payment/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Payment/App/Enums/{PaymentIntentStatus,PaymentStatus,PaymentGatewayProvider}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `PaymentGateway`/`PaymentIntent`/`Payment` models

---

## Phase 2: US1 — Gateway Configuration

**Goal**: Tenant Admin manages gateway config; credentials never exposed.

- [ ] T005 [US1] Create `Modules/Payment/App/Contracts/{PaymentServiceInterface,PaymentGatewayInterface}.php`
- [ ] T006 [US1] Create `Modules/Payment/App/Repositories/PaymentGatewayRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Implement `PaymentGateway::setConfigAttribute()`/`decryptConfig()` encrypted write-only accessor pattern (mirroring `ShippingProvider`'s `TenantShippingProvider::setCredentialsAttribute()`, 048's precedent)
- [ ] T008 [US1] Create `Modules/Payment/App/Http/Controllers/Tenant/PaymentGatewayController.php` + `Modules/Payment/App/Http/Requests/Tenant/PaymentGateway/{Store,Update}PaymentGatewayRequest.php`
- [ ] T009 [US1] Create `Modules/Payment/App/Http/Resources/Tenant/PaymentGateway/{PaymentGatewayResource,PaymentGatewayCollection}.php` — never include `config`
- [ ] T010 [US1] Feature test: gateway CRUD, credential never exposed in any response, in `Modules/Payment/tests/Feature/PaymentServiceTest.php` (depends on T005-T009)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — PaymentInitiatorInterface Binding

**Goal**: Order's checkout step 7 resolves to a working Payment implementation.

- [ ] T011 [US2] Create `Modules/Payment/App/Gateways/CodGateway.php` implementing `PaymentGatewayInterface` (immediate-success `createIntent()`, no-op `confirmPayment()`/`refund()`, `verifyWebhookSignature()` always true)
- [ ] T012 [US2] Create `Modules/Payment/App/Repositories/{PaymentIntentRepository,PaymentRepository}.php`
- [ ] T013 [US2] Implement `PaymentService` implementing both `PaymentServiceInterface` and `Modules\Order\App\Contracts\PaymentInitiatorInterface` (`initiate()` creates a `PaymentIntent` via the tenant's active gateway, returns `PaymentInitiationResult`)
- [ ] T014 [US2] Bind `PaymentServiceInterface` and `Modules\Order\App\Contracts\PaymentInitiatorInterface` to `PaymentService`, and `PaymentGatewayInterface` to `CodGateway`, in `PaymentServiceProvider::register()`
- [ ] T015 [US2] Feature test: `Order`'s checkout calls `PaymentInitiatorInterface::initiate()` and receives a concrete COD result, in `Modules/Payment/tests/Feature/PaymentServiceTest.php` (depends on T011-T014)

**Checkpoint**: US2 complete — checkout's payment step actually works end-to-end.

---

## Phase 4: US3 — Webhook-Driven State Transitions

**Goal**: Order/payment state changes exclusively via signature-verified webhooks.

- [ ] T016 [US3] Create `Modules/Payment/App/Http/Controllers/Webhook/PaymentWebhookController.php` + `routes/webhook.php` (public, no guard — signature is the trust boundary, mirroring `048-shipping-provider-audit`'s `ShippingWebhookController`)
- [ ] T017 [US3] Create `Modules/Payment/App/Jobs/ProcessPaymentWebhookJob.php` (queue: critical) — parses `event_type`, updates `PaymentIntent`/`Payment`/`Order`, fires `PaymentSucceeded`/`PaymentFailed` domain events
- [ ] T018 [US3] Wire `PaymentSucceeded` → `Order`'s `OrderConfirmed`, `PaymentFailed` → `Order`'s `OrderPaymentFailed` + `InventoryServiceInterface::releaseReservation()`
- [ ] T019 [US3] Implement webhook tenant resolution: look up `PaymentIntent`/`Payment` by `provider`+`provider_intent_id`/`provider_transaction_id`, read `tenant_id` from the matched row (never from the payload directly); orphan events (no match) stored with `processed = false`, not dropped
- [ ] T020 [US3] Feature test: invalid signature rejected with no state change; valid `payment.succeeded` fires `OrderConfirmed`; valid `payment.failed` releases inventory and fires `OrderPaymentFailed`; orphan event quarantined, in `Modules/Payment/tests/Feature/WebhookProcessingTest.php` (depends on T016-T019)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Idempotent Webhook Processing

- [ ] T021 [US4] Compute `payment_events.idempotency_key` as `"{provider}:{provider_event_id}"` at ingestion; check for an existing row before dispatching `ProcessPaymentWebhookJob` (200 no-op on duplicate)
- [ ] T022 [US4] Feature test: a replayed webhook event (same provider+event id) is a safe no-op — no second `OrderConfirmed`, in `Modules/Payment/tests/Feature/WebhookProcessingTest.php` (depends on T021)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Currency Validation

- [ ] T023 [US5] In `PaymentService::initiate()`/`createIntent()`, validate the order's `currency_id` against the tenant's active gateway's supported currency before any provider call; throw a clear, typed exception on mismatch
- [ ] T024 [US5] Feature test: currency mismatch blocked at initiation with a clear error, in `Modules/Payment/tests/Feature/PaymentServiceTest.php` (depends on T023)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — RBAC and Surfaces

- [ ] T025 [US6] Create `Modules/Payment/config/{acl,tenant_acl}.php` registering `payments.gateways.manage/transactions.show/export` (admin), tenant equivalents
- [ ] T026 [US6] Register configs in `PaymentServiceProvider::registerConfig()`
- [ ] T027 [US6] Create `Modules/Payment/App/Http/Controllers/{Admin,User}/PaymentController.php` (Admin: read-only cross-tenant; User: payment methods + pay action, replacing the stub) and wire `admin-api.php`/`user-api.php` routes
- [ ] T028 [US6] Create `Modules/Payment/App/Http/Resources/{Admin,User}/Payment/{PaymentResource,PaymentCollection}.php`
- [ ] T029 [US6] Feature test: guard + permission matrix (401/403) across Admin/Tenant/User surfaces, in `Modules/Payment/tests/Feature/PaymentControllerTest.php` (depends on T025-T028)
- [ ] T030 [US6] Feature test: `PaymentGateway.config` never appears in any serialized response across any surface, in `Modules/Payment/tests/Feature/GatewayCredentialSecurityTest.php` (depends on T009, T028)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T031 [P] Run `./vendor/bin/pint` against all new `Modules/Payment` files
- [ ] T032 Run `specs/051-payment/quickstart.md` scenarios 1–4 end-to-end
- [ ] T033 Run `Modules/Order/tests/Feature/CheckoutServiceTest.php` to confirm the `PaymentInitiatorInterface` binding doesn't regress Order's own checkout tests
- [ ] T034 Correct `documentation/modules/payment.md` to remove the Refund model/service description (owned by `Modules/Refund` per this spec's Compliance Gaps correction) and update the stale "Scaffolded" status banner
- [ ] T035 Update `specs/SPEC-KIT-BACKLOG.md` row for `051-payment` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories.
- **US2 (Phase 3)**: Depends on US1 (needs a gateway to initiate against).
- **US3 (Phase 4)**: Depends on US2 (needs a `PaymentIntent` to receive webhooks against).
- **US4 (Phase 5)**: Depends on US3 (extends the webhook ingestion path).
- **US5 (Phase 6)**: Depends on US2 (extends `initiate()`).
- **US6 (Phase 7)**: Depends on US1-US3 (wires the full surface once underlying logic exists).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (gateway config) → US2 (PaymentInitiatorInterface binding) — the critical path: checkout actually works end-to-end with COD.
2. **STOP and VALIDATE** with quickstart.md scenario 1, and confirm Order's own checkout test suite still passes.
3. US3 (webhook state transitions) → US4 (idempotency) — validate with quickstart.md scenario 2.
4. US5 (currency validation) → US6 (full RBAC/surface wiring) — validate with quickstart.md scenarios 3–4.
