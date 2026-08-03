# Tasks: OrderReturn Module — Implementation

**Input**: Design documents from `/specs/053-order-return/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module; Constitution Principle VII requires coverage from day one; final module in Tier 7.

**Organization**: US1 = Return Eligibility, US2 = Status State Machine, US3 = Vendor-Scoped Approval/Inspection, US4 = Inspection-Driven Restocking, US5 = Refund Triggering, US6 = Return Window Configuration, US7 = RBAC and Surfaces.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `053-order-return` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/OrderReturn/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/OrderReturn/App/Enums/{ReturnStatus,ReturnItemCondition,RefundMethod}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `ReturnRequest`/`ReturnItem` models

---

## Phase 2: US6 — Return Window Configuration (foundational)

**Goal**: A return-window source exists before eligibility checking builds on top of it.

- [ ] T005 [US6] Create `Modules/OrderReturn/App/Contracts/ReturnPolicyServiceInterface.php` and `Modules/OrderReturn/App/Services/ReturnPolicyService.php` implementing `getReturnWindowDays(int $tenantId): int` reading `config('orderreturn.return_window_days', 14)` (interim source per REQ-053-006/research.md — `$tenantId` kept in the signature for future per-tenant wiring)
- [ ] T006 [US6] Add `orderreturn.return_window_days` to `Modules/OrderReturn/config/config.php`

**Checkpoint**: US6 foundation complete.

---

## Phase 3: US1 — Return Eligibility

- [ ] T007 [US1] Create `Modules/OrderReturn/App/Contracts/ReturnServiceInterface.php` and `Modules/OrderReturn/App/Exceptions/ReturnIneligibleException.php`
- [ ] T008 [US1] Create `Modules/OrderReturn/App/Repositories/{ReturnRequestRepository,ReturnItemRepository}.php` extending `CustomBaseRepository`
- [ ] T009 [US1] Implement `ReturnService::checkEligibility()`: evaluates `Order.delivered_at` + `ReturnPolicyServiceInterface::getReturnWindowDays()`, and each line's product-level returnable flag; returns a specific ineligibility reason, never generic
- [ ] T010 [US1] Feature test: window-expired rejection, non-returnable-category rejection, happy path, in `Modules/OrderReturn/tests/Feature/ReturnEligibilityTest.php` (depends on T005-T009)

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Status State Machine

**Goal**: Only documented transitions succeed; Tenant Admin approval is authoritative.

- [ ] T011 [US2] Implement `ReturnService::create()` (creates `pending` `ReturnRequest` + `ReturnItem` rows after eligibility passes) and `updateStatus()` with a single declarative transition table (`pending→{approved,rejected}`, `approved→received`, `received→{restocked,exchanged}`, `restocked→refunded`) restricted to Tenant/Platform Admin actors for the terminal writes
- [ ] T012 [US2] Create `Modules/OrderReturn/App/Exceptions/InvalidReturnStatusTransitionException.php`, thrown (422) for any transition outside the table
- [ ] T013 [US2] Feature test: every allowed/disallowed transition; a Vendor Admin's own call never writes `ReturnRequest.status` directly, in `Modules/OrderReturn/tests/Feature/ReturnStatusTransitionTest.php` (depends on T011-T012)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Vendor-Scoped Approval and Inspection

**Goal**: Vendor visibility/actions never cross vendor or tenant boundaries; vendor input is advisory only.

- [ ] T014 [US3] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `ReturnItemRepository`, joining `return_items.order_item_id → order_items.variant_id → product_variants.product_id → products.vendor_id`
- [ ] T015 [US3] Implement `ReturnService::recordVendorInspection()` — sets `ReturnItem.condition`/`restock` and an advisory recommendation field, scoped by T014's join + resolved tenant + `tenant_vendors.approved`; never calls `updateStatus()`
- [ ] T016 [US3] Create `Modules/OrderReturn/App/Http/Controllers/Vendor/OrderReturnController.php` (index/show/inspect)
- [ ] T017 [US3] Feature test: cross-vendor/cross-tenant access returns 404; a Vendor Admin's inspection call never changes `ReturnRequest.status`, in `Modules/OrderReturn/tests/Feature/VendorReturnScopingTest.php` (depends on T014-T016)

**Checkpoint**: US3 complete.

---

## Phase 6: US4 — Inspection-Driven Restocking

- [ ] T018 [US4] Implement `ReturnService::restock()`: for each `ReturnItem` with `condition IN (new,good)` AND `restock=true`, call `Modules\Inventory\App\Contracts\InventoryServiceInterface` directly (real dependency, not lazy) to add stock; items failing the condition/restock check are skipped, not restocked
- [ ] T019 [US4] Feature test: only qualifying items increase Inventory's `on_hand`; damaged/unusable/`restock=false` items never do, even within the same return request, in `Modules/OrderReturn/tests/Feature/ReturnRestockTest.php` (depends on T018)

**Checkpoint**: US4 complete.

---

## Phase 7: US5 — Refund Triggering

- [ ] T020 [US5] Implement `ReturnService::triggerRefund()`: resolves `Modules\Refund\App\Contracts\RefundServiceInterface` lazily via the container, wrapping `BindingResolutionException` in `FeatureUnavailableException`; on success, calls `initiate()` with the inspected (not originally-requested) amount
- [ ] T021 [US5] Feature test: refund triggered with the inspected amount for a partially-damaged return (some lines restocked, some written off); `FeatureUnavailableException` surfaced cleanly if `Refund` isn't bound, in `Modules/OrderReturn/tests/Feature/ReturnRestockTest.php` (depends on T020)

**Checkpoint**: US5 complete.

---

## Phase 8: US7 — RBAC and Surfaces

- [ ] T022 [US7] Create `Modules/OrderReturn/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's documented permission keys (`returns.show/approve/reject/mark_received/restock/refund/export`, `return_policy.manage`, vendor equivalents)
- [ ] T023 [US7] Register configs + bind `ReturnServiceInterface`/`ReturnPolicyServiceInterface` in `OrderReturnServiceProvider`
- [ ] T024 [US7] Create `Modules/OrderReturn/App/Http/Controllers/{Admin,Tenant,User}/OrderReturnController.php` (Admin: read-only cross-tenant; Tenant: full management + return-policy; User: eligibility + create + own returns, replacing the stub) and wire all four `routes/*.php` files
- [ ] T025 [US7] Create `Modules/OrderReturn/App/Http/Requests/{Tenant,User}/OrderReturn/*Request.php` with `failedValidation()` overrides
- [ ] T026 [US7] Create `Modules/OrderReturn/App/Http/Resources/{Admin,Tenant,Vendor,User}/OrderReturn/{ReturnRequestResource,ReturnItemResource,ReturnRequestCollection}.php`
- [ ] T027 [US7] Feature test: guard + permission matrix (401/403) across all four surfaces, in `Modules/OrderReturn/tests/Feature/OrderReturnControllerTest.php` (depends on T022-T026)

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T028 [P] Run `./vendor/bin/pint` against all new `Modules/OrderReturn` files
- [ ] T029 Run `specs/053-order-return/quickstart.md` scenarios 1–4 end-to-end
- [ ] T030 Run `Modules/Inventory/tests/Feature/ReservationEngineTest.php` to confirm the restock call doesn't regress Inventory's own suite
- [ ] T031 Correct `documentation/modules/return.md`: reconcile the Business Feature Brief's contradictory state machine with the main section's schema-matching one; update the stale "Scaffolded" status banner
- [ ] T032 Update `specs/SPEC-KIT-BACKLOG.md` row for `053-order-return` to `issued` once GitHub issues are created; mark the Tier 7 checkpoint complete

---

## Phase 10 — Amendment 2026-08-03: refund delegation, preview, non-atomic boundary

> Appended after the Edge comparative review (see `spec.md` § Revision History).
> **T001–T032 above are unchanged and keep their GitHub issue mapping
> (#771–#802)**, except that any task implementing REQ-053-005 must now follow
> that requirement's rewritten (no-amount) text. These tasks are not yet
> issued — `/speckit.taskstoissues` needs a re-run scoped to T033+.

### Refund delegation (REQ-053-005, rewritten)

- [ ] T033 Change `ReturnServiceInterface::issueRefund()` to `issueRefund(ReturnRequest $return, string $method): ReturnRequest` — **drop the `$amount` parameter entirely**, so there is no way for a caller to supply one.
- [ ] T034 `ReturnService::issueRefund()` builds inspected `{order_item_id, quantity}` pairs from `ReturnItem` rows and calls `052`'s `RefundServiceInterface::initiate()`; it performs no money arithmetic. A grep of `Modules/OrderReturn` for refund-amount computation must return nothing.
- [ ] T035 Update `RefundReturnRequest` (Form Request) to accept `{method}` only; reject an `amount` key rather than silently ignoring it.
- [ ] T036 Handle a `manual_pending` refund result: the return does not reach `refunded` until that refund settles. Surface the pending settlement state on the tenant resource so it is visible, not silent.

### Return preview (REQ-053-007)

- [ ] T037 `ReturnServiceInterface::preview(Order $order, array $items): ReturnPreviewResult` — composes `checkEligibility()` with `052`'s `RefundServiceInterface::preview()`. No writes, creates no `ReturnRequest`.
- [ ] T038 [P] `ReturnPreviewResource` + route `POST /api/user/v1/orders/{order}/returns/preview`, ownership-checked against the requesting user.

### Non-atomic boundary (REQ-053-008)

- [ ] T039 Structure `issueRefund()` so the transaction boundary closes before `052`'s dispatch; on a post-dispatch cascade failure emit `Log::critical` with the return id and refund id, and leave both the refund and any inventory movement intact. Never reverse a dispatched refund, never silently un-restock.

### Tests

- [ ] T040 [P] Feature test: `issueRefund()` on a partially-damaged return refunds exactly the inspected quantities; a requested quantity above the line's remaining refundable quantity is rejected by `052`'s validation, not by a duplicate check here.
- [ ] T041 [P] Feature test: a return against a manual-gateway order produces a `manual_pending` refund and the return does not reach `refunded` until it is settled.
- [ ] T042 [P] Feature test: preview writes nothing and its refund figure equals what `issueRefund()` subsequently produces for the same lines and quantities.
- [ ] T043 [P] Feature test: forced post-dispatch failure leaves refund + inventory movement intact and emits a `critical` log entry.

### Docs

- [ ] T044 Re-run `documentation/postman/_build_{tenant,user}.cjs` for the new routes, then `_verify_routes.cjs`.
- [ ] T045 Verify `documentation/modules/return.md` records the restocking-fee policy as Open decision #3 with its blocking questions (already written 2026-08-03 — this task is the verification, not the write).

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US6 (Phase 2)**: Foundational — the return-window source must exist before US1's eligibility check.
- **US1 (Phase 3)**: Depends on US6.
- **US2 (Phase 4)**: Depends on US1 (needs eligibility-checked requests to transition).
- **US3 (Phase 5)**: Depends on US2 (needs the state machine's actor-restriction to enforce advisory-only).
- **US4 (Phase 6)**: Depends on US2/US3 (restock only runs on `received→restocked`, using inspection data from US3).
- **US5 (Phase 7)**: Depends on US4 (refund amount is the inspected/restocked amount).
- **US7 (Phase 8)**: Depends on US1-US5 (wires the full surface once underlying logic exists).
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US6 (return-window config) → US1 (eligibility) → US2 (state machine) — the core: a request is created correctly and only transitions via the documented graph.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (vendor scoping/advisory) → US4 (restock) — validate with quickstart.md scenario 3 and the Inventory regression check.
4. US5 (refund trigger) → US7 (full RBAC/surface wiring) — validate with quickstart.md scenario 4; this closes out Tier 7 end to end.

### Phase 10 ordering (amendment)

5. **Blocked on `052`'s Phase 9** — T033–T036 need `initiate()`'s
   lines-and-quantities signature, and T037 needs `052`'s `preview()`. Do not
   start before those land.
6. T033–T036 (refund delegation) first — T033's signature change is what makes
   the "no caller-supplied amount" guarantee structural rather than a
   convention.
7. T037–T038 (preview) next; depends on `052-refund`'s own `052:T047`
   (`RefundServiceInterface::preview()`). *Cross-spec references in this file
   are always written `<spec>:<task>`.*
8. T039 (non-atomic boundary) once delegation exists.
9. T040–T045 (tests, Postman, docs) last.
