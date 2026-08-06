# Tasks: Outbound Tenant Webhooks

**Input**: Design documents from `/specs/069-webhook/`
**Prerequisites**: `spec.md`, `plan.md`, `research.md`, `data-model.md`,
`contracts/api-contracts.md`, `quickstart.md`

**Revision note**: `T001–T030` were issued from the superseded 2026-07-10 plan.
They are not reused here because the old dependency assumptions and retry policy were
incorrect. This complete replacement graph begins at `T031`, allowing
`/speckit.taskstoissues` to create deduplicated amendment issues without confusing
them with issues #1193–#1222.

**Tests**: Required by the approved specification and Constitution Principle VII.
Tests are written but MUST NOT be executed without separate owner confirmation.

## Phase 1: Setup and Schema Foundation

**Purpose**: Correct the scaffold and create the persistence/security primitives used
by every story.

- [x] T031 Add strict types and remove the out-of-scope User controller/route while keeping Vendor empty in `Modules/Webhook/App/Http/Controllers/User/WebhookController.php`, `Modules/Webhook/routes/user-api.php`, and `Modules/Webhook/routes/vendor-api.php`
- [x] T032 Register `Modules/Webhook/tests` in `phpunit.xml` without running the suite
- [x] T033 Create integer-backed delivery and attempt-trigger enums with standard helpers in `Modules/Webhook/App/Enums/TenantWebhookDeliveryStatus.php` and `Modules/Webhook/App/Enums/WebhookAttemptTrigger.php`
- [x] T034 Create the reversible hardening migration for subscription health/block fields, delivery UUID/event/payload/retry fields, integer status conversion, and attempt table in `Modules/Webhook/Database/migrations/2026_08_06_000000_harden_outbound_webhooks.php`
- [x] T035 Update subscription and delivery casts/fillables/relations and add the attempt model in `Modules/Webhook/App/Models/TenantWebhook.php`, `Modules/Webhook/App/Models/TenantWebhookDelivery.php`, and `Modules/Webhook/App/Models/TenantWebhookDeliveryAttempt.php`
- [x] T036 [P] Update tenant-aware filters for URL, event, active/block/health, status, date, webhook, and delivery fields in `Modules/Webhook/App/Filters/TenantWebhookFilter.php` and `Modules/Webhook/App/Filters/TenantWebhookDeliveryFilter.php`
- [x] T037 Create tenant-scoped subscription/delivery/attempt repositories extending `CustomBaseRepository` in `Modules/Webhook/App/Repositories/TenantWebhookRepository.php`, `Modules/Webhook/App/Repositories/TenantWebhookDeliveryRepository.php`, and `Modules/Webhook/App/Repositories/TenantWebhookDeliveryAttemptRepository.php`

**Checkpoint**: Schema and repository foundation are ready; no network path exists yet.

---

## Phase 2: Foundational Security and Catalog

**Purpose**: Block unsafe destinations and define the only event/payload shapes the
delivery path may accept.

- [x] T038 Create the unsafe-destination exception and HTTPS/443 URL parser in `Modules/Webhook/App/Exceptions/UnsafeWebhookUrlException.php` and `Modules/Webhook/App/Services/SubscriberUrlValidator.php`
- [x] T039 Implement multi-address public-IP validation and per-attempt cURL `CURLOPT_RESOLVE` pinning with redirect denial in `Modules/Webhook/App/Services/SubscriberUrlValidator.php`
- [x] T040 [P] Add the canonical v1 event-name catalog, schema version, retry delays, and limits in `Modules/Webhook/App/Support/WebhookEventCatalog.php` and `Modules/Webhook/config/config.php`
- [x] T041 Implement explicit allowlisted producer-event mapping, deterministic event keys, and tenant extraction in `Modules/Webhook/App/Support/WebhookEventSerializer.php`
- [x] T042 [P] Write URL/IP/DNS-rebinding/redirect/port validation coverage without executing it in `Modules/Webhook/tests/Unit/SubscriberUrlValidatorTest.php`
- [x] T043 [P] Write catalog allowlist, payload-redaction, event-key, and cross-tenant serializer coverage without executing it in `Modules/Webhook/tests/Unit/WebhookEventSerializerTest.php`

**Checkpoint**: All inputs to subscription and delivery are bounded before APIs are exposed.

---

## Phase 3: User Story 1 — Secure Subscription Management (P1)

**Goal**: A Tenant Admin can safely manage only its own subscriptions and secret.

**Independent Test**: Create a public HTTPS subscription, observe the generated secret
once, read it without the secret, rotate it, and receive 404 from a second tenant.

- [x] T044 [US1] Define management and dispatch contracts in `Modules/Webhook/App/Contracts/WebhookServiceInterface.php` and `Modules/Webhook/App/Contracts/WebhookDispatcherServiceInterface.php`
- [x] T045 [US1] Implement tenant-scoped CRUD, generated encrypted secret, rotation, block-aware activation, and deletion transactions in `Modules/Webhook/App/Services/WebhookService.php`
- [x] T046 [P] [US1] Create Store/Update validation requests with prohibited tenant/internal fields and mandatory failed-validation envelopes in `Modules/Webhook/App/Http/Requests/Tenant/Webhook/StoreWebhookRequest.php` and `Modules/Webhook/App/Http/Requests/Tenant/Webhook/UpdateWebhookRequest.php`
- [x] T047 [P] [US1] Create secret rotation and test-delivery requests in `Modules/Webhook/App/Http/Requests/Tenant/Webhook/RotateWebhookSecretRequest.php` and `Modules/Webhook/App/Http/Requests/Tenant/Webhook/TestWebhookRequest.php`
- [x] T048 [US1] Create secret-safe Tenant subscription resources/collection in `Modules/Webhook/App/Http/Resources/Tenant/Webhook/TenantWebhookResource.php` and `Modules/Webhook/App/Http/Resources/Tenant/Webhook/TenantWebhookCollection.php`
- [x] T049 [US1] Implement Tenant subscription CRUD/rotate actions through `WebhookServiceInterface` in `Modules/Webhook/App/Http/Controllers/Tenant/WebhookController.php`
- [x] T050 [US1] Define guarded/permitted Tenant subscription routes and names in `Modules/Webhook/routes/tenant-api.php`
- [x] T051 [P] [US1] Write secret lifecycle, validation, tenant isolation, and wrong-tenant 404 feature coverage without executing it in `Modules/Webhook/tests/Feature/TenantWebhookManagementTest.php`

**Checkpoint**: US1 is independently complete.

---

## Phase 4: User Story 2 — Signed Versioned Delivery (P1)

**Goal**: A committed event creates one immutable, HMAC-signed queued delivery per
matching subscription.

**Independent Test**: Dispatch a catalog event, verify one row per subscription,
stable UUID/body/timestamp, and an independently computed signature.

- [x] T052 [US2] Implement transactional at-most-once delivery creation and after-commit queue dispatch in `Modules/Webhook/App/Services/WebhookDispatcherService.php`
- [x] T053 [US2] Implement exact v1 envelope serialization and timestamp-bound HMAC headers in `Modules/Webhook/App/Services/WebhookDeliveryService.php`
- [x] T054 [US2] Create the queued network worker with current-state recheck, pinned destination, bounded timeouts/response, and attempt persistence in `Modules/Webhook/App/Jobs/DeliverWebhookJob.php`
- [x] T055 [US2] Add Tenant delivery list/detail actions and nested ownership enforcement in `Modules/Webhook/App/Services/WebhookService.php` and `Modules/Webhook/App/Http/Controllers/Tenant/WebhookController.php`
- [x] T056 [US2] Create secret-safe delivery/attempt resources and collection in `Modules/Webhook/App/Http/Resources/Tenant/Webhook/TenantWebhookDeliveryResource.php`, `Modules/Webhook/App/Http/Resources/Tenant/Webhook/TenantWebhookDeliveryAttemptResource.php`, and `Modules/Webhook/App/Http/Resources/Tenant/Webhook/TenantWebhookDeliveryCollection.php`
- [x] T057 [US2] Wire Tenant delivery list/detail and test-delivery endpoints in `Modules/Webhook/routes/tenant-api.php`
- [x] T058 [P] [US2] Write signed-body, timestamp-tamper, at-most-once, after-commit, response-limit, and no-network-in-producer coverage without executing it in `Modules/Webhook/tests/Feature/SignedWebhookDeliveryTest.php`

**Checkpoint**: US2 is independently complete.

---

## Phase 5: User Story 3 — Automatic Retry and Manual Replay (P1)

**Goal**: Transient failures receive five jittered retries and owned deliveries can
be replayed manually without changing their public identity/body.

**Independent Test**: Six automatic failures exhaust delivery; manual replay preserves
UUID/body, records actor/trigger, and never schedules a seventh automatic attempt.

- [x] T059 [US3] Implement automatic failure state, six-attempt cap, jittered delay selection, success reset, and exhaustion behavior in `Modules/Webhook/App/Services/WebhookDeliveryService.php`
- [x] T060 [US3] Implement due-delivery locking and redispatch sweep in `Modules/Webhook/App/Jobs/RetryFailedWebhookDeliveriesJob.php`
- [x] T061 [US3] Implement block/SSRF-safe manual replay with actor attribution and stable identity/body in `Modules/Webhook/App/Services/WebhookService.php`
- [x] T062 [US3] Add the Tenant manual replay controller action and permission route in `Modules/Webhook/App/Http/Controllers/Tenant/WebhookController.php` and `Modules/Webhook/routes/tenant-api.php`
- [x] T063 [P] [US3] Write retry-delay/cap/concurrency, stable manual replay, actor attribution, and cross-tenant rejection coverage without executing it in `Modules/Webhook/tests/Feature/WebhookRetryTest.php`

**Checkpoint**: US3 is independently complete.

---

## Phase 6: User Story 4 — Containment and Platform Control (P1)

**Goal**: Three-day failures disable and notify; Platform Admin can block/unblock
abusive subscriptions while tenants cannot bypass the block.

**Independent Test**: A continuous three-day window disables once, a success resets
it, and an admin block remains authoritative over tenant activation.

- [x] T064 [US4] Implement sustained-failure counters, success reset, three-day auto-disable, and single-notification guard in `Modules/Webhook/App/Services/WebhookDeliveryService.php` and `Modules/Webhook/App/Jobs/RetryFailedWebhookDeliveriesJob.php`
- [x] T065 [US4] Create the queued tenant-admin disable notification in `Modules/Webhook/App/Notifications/WebhookSubscriptionDisabledNotification.php` and translation keys in `Modules/Webhook/lang/en/app.php` and `Modules/Webhook/lang/ar/app.php`
- [x] T066 [US4] Implement Admin subscription/delivery health, nested detail, block, and unblock service operations in `Modules/Webhook/App/Services/WebhookService.php`
- [x] T067 [P] [US4] Create Admin block request and health resources in `Modules/Webhook/App/Http/Requests/Admin/Webhook/BlockWebhookRequest.php` and `Modules/Webhook/App/Http/Resources/Admin/Webhook/*.php`
- [x] T068 [US4] Implement Admin health/block controller actions and guarded permission routes in `Modules/Webhook/App/Http/Controllers/Admin/WebhookController.php` and `Modules/Webhook/routes/admin-api.php`
- [x] T069 [P] [US4] Write three-day/reset/single-notification, block authority, attribution, and Admin permission coverage without executing it in `Modules/Webhook/tests/Feature/WebhookContainmentTest.php`

**Checkpoint**: US4 is independently complete.

---

## Phase 7: User Story 5 — Full V1 Event Integration (P2)

**Goal**: Every documented v1 event originates from a real committed domain
transition and reaches Webhook through a producer-owned event.

**Independent Test**: Exercise each event transition and verify the expected catalog
name, deterministic key, tenant ID, allowlisted data, and no delivery on rollback.

- [x] T070 [US5] Register one queued outbound listener for existing Order/Payment/Refund/Inventory and new producer events in `Modules/Webhook/App/Listeners/DispatchOutboundWebhook.php` and `Modules/Webhook/App/Providers/EventServiceProvider.php`
- [x] T071 [US5] Dispatch the existing OrderPlaced event after committed checkout order creation and preserve existing Order transition events in `Modules/Order/App/Services/CheckoutService.php`
- [x] T072 [US5] Add producer-owned shipment status event dispatch after committed status changes in `Modules/Shipping/App/Events/ShipmentStatusChanged.php` and `Modules/Shipping/App/Services/ShipmentService.php`
- [x] T073 [US5] Add producer-owned review publication event/observer registration in `Modules/Review/App/Events/ReviewPublished.php`, `Modules/Review/App/Observers/ReviewObserver.php`, and `Modules/Review/App/Providers/ReviewServiceProvider.php`
- [x] T074 [US5] Add producer-owned return transition event dispatch after commit in `Modules/OrderReturn/App/Events/ReturnStatusChanged.php` and `Modules/OrderReturn/App/Services/ReturnService.php`
- [x] T075 [US5] Add producer-owned tenant user registration event dispatch after creation in `Modules/User/App/Events/UserRegistered.php` and `Modules/User/App/Services/UserService.php`
- [x] T076 [US5] Map existing payment success/failure, refund success, inventory low-stock, and order transition events to all documented catalog names in `Modules/Webhook/App/Support/WebhookEventSerializer.php`
- [x] T077 [P] [US5] Write end-to-end catalog event, rollback, dedupe, tenant-scope, and payload-redaction coverage without executing it in `Modules/Webhook/tests/Feature/WebhookEventIntegrationTest.php`

**Checkpoint**: US5 is independently complete and the documented v1 catalog is real.

---

## Phase 8: Wiring, RBAC, Scheduling, and Documentation

- [x] T078 Register ACL catalogs, configs, service bindings, providers, and the five-minute retry/disable schedule in `Modules/Webhook/config/acl.php`, `Modules/Webhook/config/tenant_acl.php`, and `Modules/Webhook/App/Providers/WebhookServiceProvider.php`
- [x] T079 Correct API route prefixes/names and add strict types across Webhook providers/routes in `Modules/Webhook/App/Providers/RouteServiceProvider.php`, `Modules/Webhook/App/Providers/EventServiceProvider.php`, and `Modules/Webhook/routes/*.php`
- [x] T080 [P] Add Webhook translation messages for API, validation, status, and security errors in `Modules/Webhook/lang/en/app.php` and `Modules/Webhook/lang/ar/app.php`
- [x] T081 [P] Update `documentation/modules/webhook.md` and `documentation/README.md` to implemented status, v1 catalog, six-attempt policy, reversible secret protection, versioned signature, Admin/Tenant APIs, schedule, and remaining Vendor Phase 2 scope
- [x] T082 Update `specs/SPEC-KIT-BACKLOG.md` with the replan/amendment issue range and implementation status without erasing prior issue history
- [x] T083 Run `./vendor/bin/pint` only on changed PHP files and perform `./vendor/bin/pint --test` static style verification; do not run PHPUnit
- [x] T084 Perform static quickstart/route/config/container/schema review, `php -l` on changed PHP files, `git diff --check`, and mark all tasks complete in `specs/069-webhook/tasks.md` without running tests or migrations

---

## Dependencies & Execution Order

- Phase 1 is foundational and blocks every story.
- Phase 2 depends on Phase 1 and blocks subscription/delivery exposure.
- US1 depends on Phases 1–2.
- US2 depends on US1 and the immutable payload/schema foundation.
- US3 depends on US2's worker and attempt records.
- US4 depends on US3's failure signals but is independently verifiable afterward.
- US5 depends on US2 and can proceed independently of US3/US4 once dispatch exists.
- Wiring/documentation depends on all selected stories.

## Parallel Opportunities

- T036, T040, T042, and T043 touch separate filter/config/test files after schema
  decisions are fixed.
- Request/resource/test tasks marked `[P]` can proceed beside their service work.
- Producer tasks T071–T075 modify separate modules and can be implemented in parallel
  after the serializer contract is stable.

## Implementation Strategy

1. Build schema, repositories, URL boundary, and catalog.
2. Deliver US1 and US2 as the security-critical MVP.
3. Add retry/replay and sustained-failure containment.
4. Wire the full current event catalog through producer-owned events.
5. Finish RBAC/scheduling/docs, format changed PHP, and perform non-test verification.

No test command or migration command is authorized by this task.

## Requirement Traceability

| Requirement | Implementing tasks |
|---|---|
| REQ-069-001 | T044–T051 |
| REQ-069-002 | T038–T040, T045–T050 |
| REQ-069-003 | T040–T043, T070–T077 |
| REQ-069-004 | T041, T043, T070–T077 |
| REQ-069-005 | T034–T035, T052–T058 |
| REQ-069-006 | T038–T039, T052–T058 |
| REQ-069-007 | T034, T041, T052, T070–T077 |
| REQ-069-008 | T033–T035, T053–T060, T063 |
| REQ-069-009 | T055–T063 |
| REQ-069-010 | T064–T069, T078 |
| REQ-069-011 | T036–T037, T048–T051, T055–T057, T066–T068 |
| REQ-069-012 | T039, T041–T043, T053–T058, T063, T069, T077 |
