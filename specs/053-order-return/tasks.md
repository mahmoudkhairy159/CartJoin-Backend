# Tasks: OrderReturn Module — Implementation

**Input**: Design documents from `/specs/053-order-return/`
**Prerequisites**: spec.md, plan.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

> **Rebuilt 2026-08-04.** The previous T001–T045 list was written against a
> dependency tree that no longer exists (Refund unbuilt, no schema gaps
> known). It is superseded in full. Task numbering restarts; the earlier
> GitHub issues (#771–#802) map onto the new list by user story, not by id.

**Tests**: included — net-new module, Constitution Principle VII.

**Stories**: US1 eligibility · US2 state machine · US3 vendor scoping ·
US4 restocking · US5 refund · US6 policy/config · US7 surfaces & RBAC ·
US8 reverse logistics.

## Phase 1: Foundations

- [x] T001 Register a `OrderReturn` test suite in `phpunit.xml`
- [x] T002 `Modules/OrderReturn/config/config.php` — `return_window_days` (default 14)
- [x] T003 Enums: `ReturnStatus` (int + transition table), `ReturnItemCondition` (+`isRestockable()`), `ReturnRefundMethod`, `VendorReturnRecommendation`
- [x] T004 Migration edits: `return_requests` (tinyint enums, `approved_by_type/approved_at/rejected_at/rejection_reason/refunded_at`), `return_items` (tinyint enums, `vendor_recommendation/inspection_notes/inspected_at/restocked_at`, `UNIQUE(return_request_id, order_item_id)`)
- [x] T005 New migration `create_return_status_history`
- [x] T006 New migration `add_is_returnable_to_products` + `Product::$fillable`/casts
- [x] T007 Models: enum casts, `ReturnStatusHistory`, `ReturnRequest::statusHistory()`, `ReturnItem::orderItem()`

## Phase 2: Cross-module enablers

- [x] T008 `InventoryServiceInterface::restock()` + `InventoryService::restock()` — atomic `on_hand` increment + one `InventoryMovementType::RETURN` movement referencing the caller's model
- [x] T009 Promote `refundableBalanceForLines()` onto `RefundServiceInterface` (no implementation change)

## Phase 3: US6 — policy (foundational)

- [x] T010 `ReturnPolicyServiceInterface` + `ReturnPolicyService`: `getReturnWindowDays()`, `resolveDeliveredAt()` (shipments → order status history → null), `isWithinWindow()`

## Phase 4: US1 — eligibility

- [x] T011 `ReturnServiceInterface`, `ReturnIneligibleException` (422), `InvalidReturnStatusTransitionException` (422)
- [x] T012 `ReturnRequestRepository` / `ReturnItemRepository` on `CustomBaseRepository`, incl. `whereOwnedByVendor()` and `returnedQuantityForOrderItem()`
- [x] T013 `ReturnService::checkEligibility()` — delivery, window, line membership, returnable flag, unit guard (REQ-053-009); per-line reason codes
- [x] T014 Feature test `ReturnEligibilityTest`

## Phase 5: US2 — state machine

- [x] T015 `ReturnService::create()` — eligibility gate, `return_number` generation, items, `pending` history row
- [x] T016 `ReturnService::transition()` — row lock, `ReturnStatus::canTransitionTo()`, history write; `approve`/`reject`/`markReceived` on top of it
- [x] T017 Feature test `ReturnStatusTransitionTest` (allowed, disallowed, write-off shortcut, history rows)

## Phase 6: US3 — vendor scoping

- [x] T018 `ReturnService::recordVendorInspection()` + `findForVendor`/`listForVendor` with own-lines-only eager loading
- [x] T019 `Vendor/OrderReturnController` + `vendor-api.php` + `ResolveVendorTenantMiddleware` on the prefix
- [x] T020 Feature test `VendorReturnScopingTest` (cross-vendor 404, cross-tenant 404, own lines only, status unchanged)

## Phase 7: US4 — restocking

- [x] T021 `ReturnService::restock()` — qualifying lines only, per-line `restocked_at` for idempotency, `received→restocked`
- [x] T022 Feature test `ReturnRestockTest` (qualifying vs not, movement type, idempotency)

## Phase 8: US5 — refund

- [x] T023 `ReturnService::issueRefund()` — inspected lines → `refundableBalanceForLines()` → `initiate()`; transaction closes before dispatch; `Log::critical` on post-dispatch cascade failure; `refunded` only when no leg is still `manual_pending`
- [x] T024 Feature test `ReturnRefundTest` (delegation, inspected quantities, manual-gateway pending, no local math)

## Phase 9: US7/US8 — surfaces, RBAC, reverse logistics

- [x] T025 `config/{acl,tenant_acl,vendor_acl}.php` + `lang/{en,ar}/app.php`
- [x] T026 `OrderReturnServiceProvider` — bind both interfaces, merge the three ACL configs
- [x] T027 Form Requests (User/Tenant/Vendor) on `BaseFormRequest`; refund request declares `amount` `prohibited`
- [x] T028 Resources for all four surfaces incl. eligibility + preview
- [x] T029 Controllers Admin/Tenant/User (User replaces the stub) + `attachShipment` (US8)
- [x] T030 Route files for all four surfaces with per-action permission middleware

## Phase 10: Polish

- [x] T031 `./vendor/bin/pint` over the touched files
- [ ] T032 Run the OrderReturn, Refund and Inventory suites — no regressions *(requires human approval to run tests; **currently blocked**, see below)*
- [x] T033 Update `documentation/modules/return.md` (schema, endpoints, resolved decisions, status banner) and reconcile its contradictory Business Feature Brief state machine
- [ ] T034 Re-run `documentation/postman/_build_{tenant,user,vendor,admin}.cjs` then `_verify_routes.cjs` *(blocked on the same boot fatal)*
- [ ] T035 Flip the `053-order-return` row in `specs/SPEC-KIT-BACKLOG.md` *(hold until T032 passes)*

### Blocker (pre-existing, outside this feature)

The application does not boot: `Modules\Order\App\Contracts\OrderServiceInterface::export(array $filters = []): string`
is incompatible with `BaseServiceInterface::export(array $filters = [], int $chunkSize = 1000)`
(`Modules/Order/App/Contracts/OrderServiceInterface.php:63`,
`Modules/Order/App/Services/OrderService.php:355`). Both files are committed
and unmodified, so this is a master-branch break, not a 053 regression — but
it blocks every artisan command, so T032 and T034 cannot be attempted until
it is fixed.

## Dependencies

Phase 1 → Phase 2 → US6 → US1 → US2 → {US3, US4} → US5 → US7/US8 → Polish.
US4 depends on T008; US5 depends on T009 and on US4's inspection data.
