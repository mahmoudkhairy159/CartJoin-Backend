# Tasks: Refund Module — Implementation

**Input**: Design documents from `/specs/052-refund/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module handling money directly; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Refund Amount Validation, US2 = Gateway Refund Execution, US3 = Vendor Visibility, US4 = Status History Audit Trail, US5 = Graceful Degradation, US6 = RBAC and Surfaces.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `052-refund` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Refund/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Refund/App/Enums/RefundStatus.php` — backed string enum (`Pending`, `Succeeded`, `Failed`) with the standard helper set
- [ ] T004 Create `Modules/Refund/App/Models/{Refund,RefundItem,RefundEvent,RefundStatusHistory}.php` with `Filterable`/`HasFactory` traits, correct relations, and the `RefundStatus` enum cast on `Refund`
- [ ] T005 Create `Modules/Refund/App/Filters/RefundFilter.php`

---

## Phase 2: US1 — Refund Amount Validation

**Goal**: A refund can never exceed the remaining refundable amount, even under concurrent requests.

- [ ] T006 [US1] Create `Modules/Refund/App/Contracts/RefundServiceInterface.php` and `Modules/Refund/App/Exceptions/RefundAmountExceededException.php`
- [ ] T007 [US1] Create `Modules/Refund/App/Repositories/RefundRepository.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Implement `RefundService::validateAmount()`: `DB::transaction()` + `lockForUpdate()` on the target `Payment` row, `bcmath`-precise sum of prior `succeeded` refunds compared against the requested amount, throwing `RefundAmountExceededException` (422) when exceeded
- [ ] T009 [US1] Feature test: over-refund rejected; two concurrent refund requests against the same order never together exceed captured amount, in `Modules/Refund/tests/Feature/RefundConcurrencyTest.php` (depends on T006-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Gateway Refund Execution

**Goal**: Refund state changes only via webhook confirmation, never a synchronous gateway response.

- [ ] T010 [US2] Implement `RefundService::initiate()`/`process()`: creates a `pending` `Refund` + `RefundItem` rows, calls `Modules\Payment\App\Contracts\PaymentGatewayInterface::refund()` with an idempotency key derived from the refund id — status stays `pending` regardless of the synchronous response
- [ ] T011 [US2] Implement `RefundService::markSucceeded()`/`markFailed()` — the only methods that transition `Refund.status`, each writing a `RefundStatusHistory` row (T014 wires the actual caller)
- [ ] T012 [US2] Feature test: `initiate()` leaves status `pending` even when the gateway call synchronously reports success; only `markSucceeded()` transitions it, in `Modules/Refund/tests/Feature/RefundWebhookTest.php` (depends on T010-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US4 — Status History Audit Trail

- [ ] T013 [US4] Confirm (via T011) every transition writes a `RefundStatusHistory` row (from/to/actor/comment) before any downstream effect
- [ ] T014 [US4] Wire `Modules\Payment\App\Jobs\ProcessPaymentWebhookJob` to call `RefundServiceInterface::markSucceeded()`/`markFailed()` when it recognizes a `refund.*` event type referencing a `Refund` row (per research.md's webhook-reuse decision — no new webhook route in this module)
- [ ] T015 [US4] Feature test: a `refund.succeeded` event processed by Payment's existing webhook job correctly calls into Refund's `markSucceeded()` and writes history, in `Modules/Refund/tests/Feature/RefundWebhookTest.php` (depends on T014)

**Checkpoint**: US4 complete.

---

## Phase 5: US3 — Vendor Visibility

- [ ] T016 [US3] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `RefundRepository`, joining `refund_items.order_item_id → order_items.variant_id → product_variants.product_id → products.vendor_id`, mirroring the established pattern
- [ ] T017 [US3] Create `Modules/Refund/App/Http/Controllers/Vendor/RefundController.php` (index/show, read-only — no approve/deny action in this MVP)
- [ ] T018 [US3] Feature test: cross-vendor/cross-tenant refund access returns 404; own-vendor access succeeds (read-only, no mutating actions exposed), in `Modules/Refund/tests/Feature/VendorRefundScopingTest.php` (depends on T016-T017)

**Checkpoint**: US3 complete.

---

## Phase 6: US5 — Graceful Degradation

- [ ] T019 [US5] Implement lazy resolution of `WalletServiceInterface`/`CommissionServiceInterface` inside `RefundService`, wrapping `BindingResolutionException` in `FeatureUnavailableException` (Cart's exception class) at the exact point each would be needed (wallet-credit execution; post-success clawback) — never at the constructor
- [ ] T020 [US5] Create `Modules/Refund/App/Http/Requests/{Tenant,User}/Refund/StoreRefundRequest.php` accepting `method: gateway|wallet` (both pass validation, per Clarifications)
- [ ] T021 [US5] Feature test: `method: wallet` passes validation, then returns a clean "feature unavailable" error from the service layer (not 422, not 500), in `Modules/Refund/tests/Feature/RefundServiceTest.php` (depends on T019-T020)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — RBAC and Surfaces

- [ ] T022 [US6] Create `Modules/Refund/config/{acl,tenant_acl,vendor_acl}.php` registering `refunds.create/show` and admin/tenant/vendor equivalents
- [ ] T023 [US6] Register configs + bind `RefundServiceInterface` in `RefundServiceProvider`
- [ ] T024 [US6] Create `Modules/Refund/App/Http/Controllers/{Admin,Tenant,User}/RefundController.php` (Admin: read-only cross-tenant; Tenant: create + list + show; User: own refunds read-only, replacing the stub) and wire all four `routes/*.php` files
- [ ] T025 [US6] Create `Modules/Refund/App/Http/Resources/{Admin,Tenant,Vendor,User}/Refund/{RefundResource,RefundCollection}.php`
- [ ] T026 [US6] Feature test: guard + permission matrix (401/403) across all four surfaces, in `Modules/Refund/tests/Feature/RefundServiceTest.php` (depends on T022-T025)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T027 [P] Run `./vendor/bin/pint` against all new `Modules/Refund` files
- [ ] T028 Run `specs/052-refund/quickstart.md` scenarios 1–4 end-to-end
- [ ] T029 Correct `documentation/modules/refund.md`'s dependency list to note that `Wallet`/`Commission`/`AuditLog` are not yet implemented (lazy ports per this spec) and update the stale "Scaffolded" status banner
- [ ] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `052-refund` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Depends on Setup (needs models).
- **US2 (Phase 3)**: Depends on US1 (initiate reuses the amount validation).
- **US4 (Phase 4)**: Depends on US2 (needs `markSucceeded()`/`markFailed()` to exist).
- **US3 (Phase 5)**: Depends on US1 (needs `Refund`/`RefundItem` rows to scope).
- **US5 (Phase 6)**: Depends on US2 (extends `initiate()`'s method handling).
- **US6 (Phase 7)**: Depends on US1-US5 (wires the full surface once underlying logic exists).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (amount validation) → US2 (gateway execution) — the core: a refund is created correctly and only ever confirmed by webhook.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US4 (webhook wiring into Payment's job) → US3 (vendor visibility) — validate with quickstart.md scenario 3.
4. US5 (graceful degradation) → US6 (full RBAC/surface wiring) — validate with quickstart.md scenario 4.
