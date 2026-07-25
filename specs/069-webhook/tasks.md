# Tasks: Webhook Module — Implementation

**Input**: Design documents from `/specs/069-webhook/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Signed Delivery, US2 = Per-Delivery Retry, US3 = Per-Webhook Auto-Disable, US4 = SSRF Protection, US5 = Real Event Wiring.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `069-webhook` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Webhook/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Webhook/App/Enums/TenantWebhookDeliveryStatus.php` — backed enum with the standard helper set
- [ ] T004 Add enum cast and `encrypted` cast (on `secret`) to `TenantWebhook`/`TenantWebhookDelivery` models
- [ ] T005 Remove `Modules/Webhook/App/Http/Controllers/User/WebhookController.php` and empty `Modules/Webhook/routes/user-api.php` (no User surface per doc's Guards header); confirm `vendor-api.php` stays empty (Phase 2)

---

## Phase 2: US4 — SSRF Protection (foundational — gates registration)

**Goal**: No subscriber URL resolving to a private/internal IP can ever be registered or delivered to.

- [ ] T006 [US4] Create `Modules/Webhook/App/Services/SubscriberUrlValidator.php` — `validate()` rejects RFC 1918/loopback/link-local ranges; `resolvePinnedIp()` returns the validated IP for connection pinning
- [ ] T007 [US4] Feature test: registering a private/loopback/link-local URL is rejected; a DNS-rebinding scenario (URL re-resolves to a private IP between validation and delivery) is still blocked at delivery time via pinning, in `Modules/Webhook/tests/Feature/SsrfProtectionTest.php` (depends on T006)

**Checkpoint**: US4 complete.

---

## Phase 3: US1 — Signed Delivery

**Goal**: Every delivered payload is verifiably HMAC-signed with a stable, per-delivery idempotency identifier.

- [ ] T008 [US1] Create `Modules/Webhook/App/Contracts/WebhookDispatcherServiceInterface.php`
- [ ] T009 [US1] Create `Modules/Webhook/App/Repositories/{TenantWebhookRepository,TenantWebhookDeliveryRepository}.php` extending `CustomBaseRepository`
- [ ] T010 [US1] Implement `WebhookDispatcherService::dispatch()` — finds active subscribed webhooks, creates `pending` deliveries, dispatches `DeliverWebhookJob` per delivery
- [ ] T011 [US1] Create `Modules/Webhook/App/Jobs/DeliverWebhookJob.php` (queued, `default` queue) — POSTs to the validated/pinned IP with `X-Webhook-Event`/`X-Webhook-Delivery-ID`/`X-Webhook-Signature` headers, records the response
- [ ] T012 [US1] Feature test: a dispatched event produces a delivery whose HMAC signature the tenant can independently verify with their own secret copy; the delivery ID is stable and unique, in `Modules/Webhook/tests/Feature/SignedDeliveryTest.php` (depends on T006-T011)

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Per-Delivery Retry

**Goal**: No single delivery is ever automatically retried more than 3 times.

- [ ] T013 [US2] Add retry scheduling to `DeliverWebhookJob`'s failure path (`next_retry_at` at 1min/5min/30min, `attempt_count` increment, permanently `failed` after the 3rd attempt)
- [ ] T014 [US2] Create `Modules/Webhook/App/Jobs/RetryFailedWebhookDeliveriesJob.php` (scheduled every 5 minutes) — re-dispatches deliveries whose `next_retry_at` has passed
- [ ] T015 [US2] Feature test: a delivery failing 3 times is never automatically retried a 4th time; it remains manually retryable, in `Modules/Webhook/tests/Feature/RetryAutoDisableTest.php` (depends on T013-T014)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Per-Webhook Auto-Disable

**Goal**: A webhook with 3 days of sustained failure is disabled and the tenant is notified; one with any success in that window is never disabled.

- [ ] T016 [US3] Implement the webhook-level sustained-failure tracking (independent of the per-delivery 3-attempt cap) and auto-disable (`is_active = false` + notification) once continuous failure spans 3 days
- [ ] T017 [US3] Feature test: continuous failure for 3 days disables the webhook and notifies the tenant admin; an intermittent success within that window prevents disabling, in `Modules/Webhook/tests/Feature/RetryAutoDisableTest.php` (depends on T016)

**Checkpoint**: US3 complete.

---

## Phase 6: US5 — Real Event Wiring

**Goal**: The two currently-real event producers actually trigger deliveries.

- [ ] T018 [US5] Add a `dispatch('inventory.low_stock', ...)` call site to Inventory's existing low-stock threshold check
- [ ] T019 [US5] Add a `dispatch('user.registered', ...)` call site to User's existing registration flow
- [ ] T020 [US5] Feature test: a genuine low-stock event and a genuine registration each produce a real delivery; other registered-but-unwired event names never fire, in `Modules/Webhook/tests/Feature/RealEventWiringTest.php` (depends on T008-T011, T018-T019)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T021 Create `Modules/Webhook/config/{acl,tenant_acl}.php` registering `webhooks.manage`/`webhooks.deliveries.view`/`webhooks.deliveries.retry`
- [ ] T022 Register configs + bind `WebhookDispatcherServiceInterface` in `WebhookServiceProvider`
- [ ] T023 Create `Modules/Webhook/App/Http/Controllers/{Admin,Tenant}/WebhookController.php` (CRUD/test/deliveries/retry for Tenant; cross-tenant delivery health for Admin) and wire `admin-api.php`/`tenant-api.php`
- [ ] T024 Create `Modules/Webhook/App/resources/{Admin,Tenant}/{TenantWebhook,TenantWebhookDelivery}/*Resource*.php` (never exposing the raw `secret` after initial creation)
- [ ] T025 Feature test: guard + permission matrix across both surfaces, in `Modules/Webhook/tests/Feature/WebhookControllerTest.php` (depends on T021-T024)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T026 [P] Run `./vendor/bin/pint` against all new `Modules/Webhook` files and the two modified files in `Inventory`/`User`
- [ ] T027 Run `specs/069-webhook/quickstart.md` scenarios end-to-end
- [ ] T028 Run `Modules/Inventory/tests/Feature/` and `Modules/User/tests/Feature/` in full to confirm the new dispatch call sites don't regress either module's existing suite
- [ ] T029 Update `documentation/modules/webhook.md`'s stale "Scaffolded" status banner; reconcile the retry-count and secret-storage inconsistencies per Compliance Gaps
- [ ] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `069-webhook` to `issued` once GitHub issues are created; mark the Tier 9 checkpoint complete

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US4 (Phase 2)**: Foundational — must exist before any real URL registration is meaningful.
- **US1 (Phase 3)**: Depends on US4.
- **US2 (Phase 4)**: Depends on US1.
- **US3 (Phase 5)**: Depends on US1/US2 (tracks the same delivery failure signal at a higher level).
- **US5 (Phase 6)**: Depends on US1.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US4 (SSRF protection) → US1 (signed delivery) — the security-critical foundation, built before any real delivery mechanism.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US2 (per-delivery retry) → US3 (auto-disable) — validate with quickstart.md scenario 3.
4. US5 (real event wiring) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out Webhook, and Tier 9, end to end.
