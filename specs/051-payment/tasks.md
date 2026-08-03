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

## Phase 9 — Amendment 2026-08-03: two gateway kinds, zero-total settlement

> Appended after the Edge comparative review (see `spec.md` § Revision History).
> **T001–T035 above are unchanged and keep their GitHub issue mapping
> (#706–#740).** These tasks are not yet issued — `/speckit.taskstoissues`
> needs a re-run scoped to T036+.

### Schema (REQ-051-006, REQ-051-008)

- [ ] T036 Migration in `Modules/Payment/Database/migrations/`: add `payments.refunded_amount` decimal(12,2) default `0` and `payments.refunded_at` timestamp nullable. Working `down()`.
- [ ] T037 Migration: add `payments.proof_path` varchar nullable and `nullableMorphs('confirmed_by')`. Working `down()`.
- [ ] T038 Migration: extend `payments.status` enum with `awaiting_confirmation` and `pending_approval`; make `provider_transaction_id` nullable and rebuild the `(provider, provider_transaction_id)` unique so multiple null-reference captures (manual, zero-total) do not collide. Working `down()`.
- [ ] T039 Migration (targets `orders`, owned here — see `data-model.md`): add `orders.paid_at` timestamp nullable and extend `orders.payment_status` enum with `awaiting_confirmation`, `pending_approval`. Working `down()`.
- [ ] T040 Extend `Modules/Order/App/Enums/PaymentStatus.php` with the two new cases, keeping its value set identical to Payment's own `PaymentStatus` enum and to `documentation/modules/payment.md` § Payment Status Reference.

### Gateway capability contract (REQ-051-006)

- [ ] T041 Add `GatewayKind` backed enum (`online`, `manual`) with the standard helper set.
- [ ] T042 Add `GatewayCapabilities` readonly DTO (`kind`, `supportsWebhook`, `supportsPartialRefund`, `requiresProof`).
- [ ] T043 Add `capabilities(): GatewayCapabilities` to `PaymentGatewayInterface`; add the `string $idempotencyKey` parameter to `refund()`.
- [ ] T044 Refactor `PaymentService` to branch on `capabilities()->kind`, never on a provider-name string. A grep for provider-name comparisons outside driver classes must return nothing.

### Manual capture path (REQ-051-006)

- [ ] T045 `BankTransferGateway` driver (`kind: manual`, `requiresProof: true`).
- [ ] T046 Update `CodGateway` to declare `kind: manual`, `requiresProof: false`; `createIntent()` returns no redirect URL and records `awaiting_confirmation`.
- [ ] T047 `PaymentService::uploadProof()` — private-disk storage, bank-transfer only (422 otherwise), user-ownership checked, `awaiting_confirmation → pending_approval`.
- [ ] T048 `PaymentService::approveManualCapture()` — writes `confirmed_by` + `paid_at`, sets `paid`, fires `PaymentSucceeded` through the **same** reconciliation path as an online capture; 422 for online gateways; idempotent no-op when already `paid`.
- [ ] T049 `PaymentService::rejectManualCapture()` — `{reason}` required, returns to `awaiting_confirmation`, clears `proof_path`, fires `ManualCaptureRejected`; never creates a second payment row.
- [ ] T050 [P] `UploadPaymentProofRequest`, `RejectManualCaptureRequest` Form Requests, each overriding `failedValidation()` per the project convention.
- [ ] T051 [P] Routes + controller actions: `POST /api/user/v1/payments/{payment}/proof`; `POST /api/tenant/v1/payments/{payment}/{approve,reject}` behind `tenantPermission:payments.capture.confirm`.
- [ ] T052 [P] Add `payments.capture.confirm` to `Modules/Payment/config/tenant_acl.php` and the permission seeder.
- [ ] T053 Remove the `POST /webhooks/cod` route from the design — manual gateways get no webhook (its "always-true signature" was an unauthenticated path to marking an order paid).

### Paymob online driver (REQ-051-007)

- [ ] T054 `PaymobGateway`: `createIntent()` returning a hosted payment URL; config read from the tenant's encrypted `payment_gateways.config`.
- [ ] T055 `PaymobGateway::verifyWebhookSignature()` — HMAC over Paymob's documented field ordering, compared with `hash_equals` (never `==`).
- [ ] T056 `PaymobGateway::refund()` — partial-amount capable, forwards the caller's idempotency key, returns a provider refund reference.
- [ ] T057 [P] Route `POST /api/webhooks/payments/paymob` wired to the existing ingestion/dedupe path from T0xx (US3/US4) — no new ingestion implementation.

### Zero-total settlement (REQ-051-008)

- [ ] T058 Add `system_credit` to `PaymentGatewayProvider`, excluded from `selectableValues()` and never persisted as a `payment_gateways` row.
- [ ] T059 `PaymentService::ensureZeroTotalSettlement(Order $order)` — creates exactly one `0.00` `paid` `system_credit` payment when `grand_total = 0.00` and no captured payment exists; idempotent on repeat calls.
- [ ] T060 Call it from the `PaymentInitiatorInterface::initiate()` path so a zero-total checkout reaches `paid` with no gateway call and no redirect.

### Tests

- [ ] T061 [P] Feature test: manual capture lifecycle — COD `awaiting_confirmation → paid`; bank transfer `awaiting_confirmation → pending_approval → paid`; reject returns to `awaiting_confirmation` and permits re-upload; `confirmed_by` is always persisted on `paid`.
- [ ] T062 [P] Feature test: approving an online gateway's payment via the manual endpoint is rejected; concurrent double-approval produces one `PaymentSucceeded` and one order confirmation.
- [ ] T063 [P] Feature test: Paymob webhook with a tampered signature writes nothing and returns 403; a valid `payment.succeeded` drives the order to `confirmed`.
- [ ] T064 [P] Feature test: a `grand_total = 0.00` order reaches `paid` via a `system_credit` payment, and a query filtered to `cod` returns no such row.
- [ ] T065 [P] Feature test: two COD orders on the same tenant both persist despite both having a null `provider_transaction_id` (guards the T038 unique rebuild).
- [ ] T066 [P] Feature test: `proof_path` is never returned as a resolvable public URL by any Resource on any guard.

### Docs

- [ ] T067 Re-run `documentation/postman/_build_{tenant,user}.cjs` for the new routes, then `_verify_routes.cjs`.
- [ ] T068 Confirm `documentation/modules/payment.md`, `documentation/workflows/payment-flow.md`, `documentation/database.md` and this spec agree on the `payments.status` / `orders.payment_status` value sets (already updated 2026-08-03 — this task is the verification, not the write).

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

### Phase 9 ordering (amendment)

5. Schema first: T036–T040 (nothing below compiles cleanly without the new
   columns and enum cases).
6. T041–T044 (capability contract) before any driver work — T044's refactor is
   what stops the manual/online split from becoming provider-name `if`s
   scattered through the service.
7. T045–T053 (manual capture) — **this is the highest-priority block**: it is
   what makes `052-refund`'s manual settlement path reachable, and COD is the
   platform's most common payment method.
8. T054–T057 (Paymob) — independent of the manual block; can run in parallel
   with it once T041–T044 land.
9. T058–T060 (zero-total) — depends on T038's nullable
   `provider_transaction_id`.
10. T061–T068 (tests, docs, Postman) last.
