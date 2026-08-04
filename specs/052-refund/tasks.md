# Tasks: Refund Module — Implementation

**Input**: Design documents from `/specs/052-refund/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module handling money directly; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Refund Amount Validation, US2 = Gateway Refund Execution, US3 = Vendor Visibility, US4 = Status History Audit Trail, US5 = Graceful Degradation, US6 = RBAC and Surfaces.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `052-refund` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Refund/tests` test suite entry to `phpunit.xml`
- [X] T003 Create `Modules/Refund/App/Enums/RefundStatus.php` — backed string enum (`Pending`, `Succeeded`, `Failed`) with the standard helper set
- [X] T004 Create `Modules/Refund/App/Models/{Refund,RefundItem,RefundEvent,RefundStatusHistory}.php` with `Filterable`/`HasFactory` traits, correct relations, and the `RefundStatus` enum cast on `Refund`
- [X] T005 Create `Modules/Refund/App/Filters/RefundFilter.php`

---

## Phase 2: US1 — Refund Amount Validation

**Goal**: A refund can never exceed the remaining refundable amount, even under concurrent requests.

- [X] T006 [US1] Create `Modules/Refund/App/Contracts/RefundServiceInterface.php` and `Modules/Refund/App/Exceptions/RefundAmountExceededException.php`
- [X] T007 [US1] Create `Modules/Refund/App/Repositories/RefundRepository.php` extending `CustomBaseRepository`
- [X] T008 [US1] Implement `RefundService::validateAmount()`: `DB::transaction()` + `lockForUpdate()` on the target `Payment` row, `bcmath`-precise sum of prior `succeeded` refunds compared against the requested amount, throwing `RefundAmountExceededException` (422) when exceeded
- [X] T009 [US1] Feature test: over-refund rejected; two concurrent refund requests against the same order never together exceed captured amount, in `Modules/Refund/tests/Feature/RefundConcurrencyTest.php` (depends on T006-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Gateway Refund Execution

**Goal**: Refund state changes only via webhook confirmation, never a synchronous gateway response.

- [X] T010 [US2] Implement `RefundService::initiate()`/`process()`: creates a `pending` `Refund` + `RefundItem` rows, calls `Modules\Payment\App\Contracts\PaymentGatewayInterface::refund()` with an idempotency key derived from the refund id — status stays `pending` regardless of the synchronous response
- [X] T011 [US2] Implement `RefundService::markSucceeded()`/`markFailed()` — the only methods that transition `Refund.status`, each writing a `RefundStatusHistory` row (T014 wires the actual caller)
- [X] T012 [US2] Feature test: `initiate()` leaves status `pending` even when the gateway call synchronously reports success; only `markSucceeded()` transitions it, in `Modules/Refund/tests/Feature/RefundWebhookTest.php` (depends on T010-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US4 — Status History Audit Trail

- [X] T013 [US4] Confirm (via T011) every transition writes a `RefundStatusHistory` row (from/to/actor/comment) before any downstream effect
- [X] T014 [US4] Wire `Modules\Payment\App\Jobs\ProcessPaymentWebhookJob` to call `RefundServiceInterface::markSucceeded()`/`markFailed()` when it recognizes a `refund.*` event type referencing a `Refund` row (per research.md's webhook-reuse decision — no new webhook route in this module)
- [X] T015 [US4] Feature test: a `refund.succeeded` event processed by Payment's existing webhook job correctly calls into Refund's `markSucceeded()` and writes history, in `Modules/Refund/tests/Feature/RefundWebhookTest.php` (depends on T014)

**Checkpoint**: US4 complete.

---

## Phase 5: US3 — Vendor Visibility

- [X] T016 [US3] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `RefundRepository`, joining `refund_items.order_item_id → order_items.variant_id → product_variants.product_id → products.vendor_id`, mirroring the established pattern
- [X] T017 [US3] Create `Modules/Refund/App/Http/Controllers/Vendor/RefundController.php` (index/show, read-only — no approve/deny action in this MVP)
- [X] T018 [US3] Feature test: cross-vendor/cross-tenant refund access returns 404; own-vendor access succeeds (read-only, no mutating actions exposed), in `Modules/Refund/tests/Feature/VendorRefundScopingTest.php` (depends on T016-T017)

**Checkpoint**: US3 complete.

---

## Phase 6: US5 — Graceful Degradation

- [X] T019 [US5] Implement lazy resolution of `WalletServiceInterface`/`CommissionServiceInterface` inside `RefundService`, wrapping `BindingResolutionException` in `FeatureUnavailableException` (Cart's exception class) at the exact point each would be needed (wallet-credit execution; post-success clawback) — never at the constructor
- [X] T020 [US5] Create `Modules/Refund/App/Http/Requests/{Tenant,User}/Refund/StoreRefundRequest.php` accepting `method: gateway|wallet` (both pass validation, per Clarifications)
- [X] T021 [US5] Feature test: `method: wallet` passes validation, then returns a clean "feature unavailable" error from the service layer (not 422, not 500), in `Modules/Refund/tests/Feature/RefundServiceTest.php` (depends on T019-T020)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — RBAC and Surfaces

- [X] T022 [US6] Create `Modules/Refund/config/{acl,tenant_acl,vendor_acl}.php` registering `refunds.create/show` and admin/tenant/vendor equivalents
- [X] T023 [US6] Register configs + bind `RefundServiceInterface` in `RefundServiceProvider`
- [X] T024 [US6] Create `Modules/Refund/App/Http/Controllers/{Admin,Tenant,User}/RefundController.php` (Admin: read-only cross-tenant; Tenant: create + list + show; User: own refunds read-only, replacing the stub) and wire all four `routes/*.php` files
- [X] T025 [US6] Create `Modules/Refund/App/Http/Resources/{Admin,Tenant,Vendor,User}/Refund/{RefundResource,RefundCollection}.php`
- [X] T026 [US6] Feature test: guard + permission matrix (401/403) across all four surfaces, in `Modules/Refund/tests/Feature/RefundServiceTest.php` (depends on T022-T025)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [X] T027 [P] Run `./vendor/bin/pint` against all new `Modules/Refund` files
- [X] T028 Run `specs/052-refund/quickstart.md` scenarios 1–4 end-to-end
- [X] T029 Correct `documentation/modules/refund.md`'s dependency list to note that `Wallet`/`Commission`/`AuditLog` are not yet implemented (lazy ports per this spec) and update the stale "Scaffolded" status banner
- [X] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `052-refund` to `issued` once GitHub issues are created

---

## Phase 9 — Amendment 2026-08-03: manual settlement, allocation, tax split, preview

> Appended after the Edge comparative review (see `spec.md` § Revision History).
> **T001–T030 above are unchanged and keep their GitHub issue mapping
> (#741–#770)**, except that any task implementing REQ-052-002 must now follow
> that requirement's rewritten (kind-aware) text. These tasks are not yet
> issued — `/speckit.taskstoissues` needs a re-run scoped to T031+.

### Schema (REQ-052-002, REQ-052-006, REQ-052-007)

- [X] T031 Migration: extend `refunds.status` enum with `manual_pending`; add `settled_at` timestamp nullable, `nullableMorphs('settled_by')`, `failure_reason` text nullable. Working `down()`.
- [X] T032 Migration: add index `refunds (payment_id, status)` — backs the headroom aggregate in REQ-052-006 step 3.
- [X] T033 Migration: add `refund_items.tax_amount` decimal(12,2) default `0`; index `(order_item_id)`; unique `(refund_id, order_item_id)`. Working `down()`.
- [X] T034 Migration (targets `orders`/`order_items`, owned here — see `data-model.md`): add `orders.refunded_total`, `order_items.refunded_amount` decimal(12,2) default `0`, `order_items.refunded_qty` integer default `0`. Working `down()`.
- [X] T035 Add `ManualPending` to the `RefundStatus` backed enum, keeping the value set identical to `documentation/modules/refund.md` and `documentation/database.md`.

### Allocation engine (REQ-052-006)

- [X] T036 `RefundService::refundableBalanceForLines()` — per-line `line_total − refunded_amount`, `bcmath`, drops zero-balance lines, rejects an over-request before any write.
- [X] T037 `RefundService::availableHeadroom(Payment $payment)` — `amount − SUM(refunds.amount WHERE status IN (pending, manual_pending, succeeded))`. **In-flight refunds must be reserved**; counting only `succeeded` is the specific bug this method exists to avoid.
- [X] T038 `RefundService::allocate()` — select the order's `paid`/`partial_refund` payments `ORDER BY id` with `lockForUpdate()`, take `min(headroom, remaining)` from each oldest-first, create one `Refund` header per payment leg.
- [X] T039 `RefundService::syncCaches()` — recompute `payments.refunded_amount`/`refunded_at`, `order_items.refunded_amount`/`refunded_qty`, `orders.refunded_total`, and the derived `payments.status` / `orders.payment_status` from the ledger. Never assign a derived status by hand.

### Per-line net/tax split (REQ-052-007)

- [X] T040 `RefundService::splitAllocationAcrossLines()` — pro-rata by refundable balance, `amount` (net) and `tax_amount` per line from the line's own effective tax ratio, **last line absorbs the rounding remainder**.

### Manual settlement path (REQ-052-002)

- [X] T041 `RefundService::process()` branches on `PaymentGatewayInterface::capabilities()->kind` (from 051), never on a provider-name string.
- [X] T042 Manual branch — commit the refund `manual_pending` immediately with no gateway call; headroom is reserved from that moment.
- [X] T043 `RefundServiceInterface::settle(Refund $refund, $actor)` — `manual_pending → succeeded`, persists `settled_at` + `settled_by` (mandatory), writes a `RefundStatusHistory` row, 422 when the refund is not `manual_pending`, and locks so concurrent calls settle exactly once.
- [X] T044 [P] `SettleRefundRequest` Form Request overriding `failedValidation()` per project convention.
- [X] T045 [P] Route `POST /api/tenant/v1/refunds/{refund}/settle` behind `tenantPermission:refunds.settle`; add the key to `Modules/Refund/config/tenant_acl.php` and the permission seeder.
- [X] T046 [P] Add a `status` filter to `RefundFilter` so `manual_pending` can be listed as an ops work queue.

### Preview (REQ-052-008)

- [X] T047 `RefundServiceInterface::preview()` — returns per-line balances, total refundable, and the payment legs with their `online|manual` settlement kind. **Must reuse T036–T038's code path**, not a parallel implementation, so a preview can never disagree with the refund it precedes. No writes, no retained locks.
- [X] T048 [P] `RefundPreviewResource` + route `POST /api/tenant/v1/orders/{order}/refunds/preview` behind `tenantPermission:refunds.show`.

### Non-atomic dispatch (REQ-052-009)

- [X] T049 Structure `process()` so the transaction boundary closes **before** the external gateway call; on a post-dispatch cascade failure emit `Log::critical` with refund id, payment id and gateway reference, and leave the refund row intact. Never delete or reverse a dispatched refund.

### Tests

- [X] T050 [P] Feature test: **a COD refund reaches a terminal state** — `manual_pending` → `settle()` → `succeeded`, with no webhook and no gateway call. This is the regression test for the blocking defect this amendment fixes; it must fail against the pre-amendment design.
- [X] T051 [P] Feature test: `settle()` on a `pending` or already-`succeeded` refund returns 422; two concurrent settles produce one settlement.
- [X] T052 [P] Feature test: two concurrent refund requests against the same order never together exceed the captured amount (exercises T038's `lockForUpdate`).
- [X] T053 [P] Feature test: a second refund request issued while a first is still `manual_pending` sees reduced headroom, not the full captured amount.
- [X] T054 [P] Feature test: an order paid by two payments produces two `Refund` rows for a refund spanning both, each with the correct gateway kind.
- [X] T055 [P] Feature test: `SUM(refund_items.amount + tax_amount) = refunds.amount` exactly, using an amount that does not divide evenly across three lines.
- [X] T056 [P] Feature test: preview and the subsequent `initiate()` return identical amounts; preview writes nothing.
- [X] T057 [P] Feature test: a refund against a `system_credit` zero-total order is rejected with `0.00` headroom, not silently accepted.
- [X] T058 [P] Feature test: forced post-dispatch cascade failure leaves the refund intact and emits a `critical` log entry.

### Docs

- [ ] T059 Re-run `documentation/postman/_build_tenant.cjs` for the new routes, then `_verify_routes.cjs`.
- [X] T060 Verify `documentation/modules/refund.md`, `documentation/database.md` and this spec agree on the `refunds.status` value set (already updated 2026-08-03 — this task is the verification, not the write).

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

1. Setup → US1 (amount validation) → US2 (execution) — the core: a refund is created correctly and only ever confirmed by the authority for its gateway kind.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US4 (webhook wiring into Payment's job) → US3 (vendor visibility) — validate with quickstart.md scenario 3.
4. US5 (graceful degradation) → US6 (full RBAC/surface wiring) — validate with quickstart.md scenario 4.

### Phase 9 ordering (amendment)

5. **Blocked on `051-payment`'s own Phase 9 tasks `051:T041`–`051:T044`** (the
   `capabilities()` contract). This spec's T041 — the manual/online branch —
   cannot start before those land. *(Note the numeric collision: `051:T041` and
   this spec's `T041` are different tasks; cross-spec references in this file
   are always written `<spec>:<task>`.)*
6. Schema first: T031–T035.
7. T036–T040 (allocation + split) before anything that dispatches — every other
   task in this phase reads the headroom and line-split logic.
8. T041–T046 (manual settlement) — **highest priority in this phase**: it is
   what makes a COD refund completable at all. T050 is its regression test.
9. T047–T048 (preview) after T036–T038, since it must reuse that code path
   rather than duplicate it. `053`'s own preview depends on this.
10. T049 (non-atomic boundary) once dispatch exists.
11. T050–T060 (tests, Postman, docs) last. T050 is the acceptance gate for this
    whole amendment.
