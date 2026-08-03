# Tasks: Order Module — Implementation

**Input**: Design documents from `/specs/050-order/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module, Constitution Principle VII requires coverage from day one; this is the platform's most consequential business logic (money, inventory, fulfillment).

**Organization**: US1 = Checkout Orchestration, US2 = Idempotent Placement, US3 = Order Status State Machine, US4 = Vendor Order-Item Scoping, US5 = Vendor Buyer-PII Redaction, US6 = Immutable Financial Snapshot, US7 = RBAC and Surfaces.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `050-order` and working tree is clean (`git status`)
- [x] T002 Add `Modules/Order/tests` test suite entry to `phpunit.xml`
- [x] T003 Create `Modules/Order/App/Enums/{OrderStatus,PaymentStatus,ShippingStatus}.php` — backed string enums with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`)
- [x] T004 Add enum casts for `status`/`payment_status`/`shipping_status` to `Order` model

---

## Phase 2: US2 — Idempotent Placement (foundational)

**Goal**: Checkout idempotency infrastructure exists before the orchestration logic is built on top of it.

- [x] T005 [US2] Write migration `add_idempotency_key_to_orders_table.php`: nullable varchar, `unique(['tenant_id', 'idempotency_key'])`, correct `down()`
- [x] T006 [US2] Add `idempotency_key` to `Order::$fillable`

**Checkpoint**: US2 foundation complete — the full idempotency behavior is verified in US1's test (T013).

---

## Phase 3: US1 — Checkout Orchestration

**Goal**: A validated cart converts to an immutable order via the documented 8-step flow, atomically, with graceful Payment/Coupon degradation.

- [x] T007 [US1] Create `Modules/Order/App/Contracts/{CheckoutServiceInterface,OrderServiceInterface,PaymentInitiatorInterface}.php`
- [x] T008 [US1] Create `Modules/Order/App/Exceptions/{CheckoutValidationException,InvalidOrderStatusTransitionException}.php`
- [x] T009 [US1] Create `Modules/Order/App/Repositories/{OrderRepository,OrderItemRepository}.php` extending `CustomBaseRepository`
- [x] T010 [US1] Implement `CheckoutService::checkout()` steps 1-4 (cart validation via `CartServiceInterface`, address validation, shipping method selection via `ShippingCalculatorServiceInterface`, server-side total recalculation) — client-submitted totals never trusted
- [x] T011 [US1] Implement step 5 (`InventoryServiceInterface::reserve()` per line, inside the same transaction; any failure aborts the whole checkout with no partial reservation) and step 6 (immutable `Order`/`OrderItem`/`OrderAddress` snapshot creation)
- [x] T012 [US1] Implement step 7 (`PaymentInitiatorInterface::initiate()` resolved lazily via the container; `BindingResolutionException` wrapped in `FeatureUnavailableException`, order stays `pending`/`payment_status=pending` rather than failing checkout) and step 8 (webhook-driven `confirmOrder()`/`failOrder()` stubs for `051-payment` to call later)
- [x] T013 [US1] Feature test: happy-path checkout, insufficient-stock abort with zero partial state (no order row, no reservation), concurrent double-submit only reserving once, in `Modules/Order/tests/Feature/CheckoutServiceTest.php` (depends on T007-T012, T005-T006)

**Checkpoint**: US1 complete — checkout produces a correct, atomic, immutable order.

---

## Phase 4: US3 — Order Status State Machine

**Goal**: Only documented transitions succeed; only Tenant/Platform Admin can cancel past `processing`.

- [x] T014 [US3] Implement `OrderService::updateStatus()` with a single declarative transition table (allowed-transitions map + actor-restriction map per Clarifications), writing an `OrderStatusHistory` row on every allowed transition
- [x] T015 [US3] Wire `OrderCancelled`/`OrderStatusChanged`/`OrderConfirmed`/`OrderDelivered` domain events (per the doc's Domain Events table) — cancellation triggers inventory release (`InventoryServiceInterface::releaseReservation()`) and, where applicable, coupon release
- [x] T016 [US3] Feature test: every allowed transition + every disallowed transition (422) + a Vendor Admin's cancellation attempt past `processing` rejected regardless of item ownership, in `Modules/Order/tests/Feature/OrderStatusTransitionTest.php` (depends on T014-T015)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Vendor Order-Item Scoping

**Goal**: Vendor visibility never crosses vendor or tenant boundaries; no new schema.

- [x] T017 [US4] Add a `whereOwnedByVendor(int $vendorId, int $tenantId)` scope/method to `OrderItemRepository`, joining `variant_id → product_variants.product_id → products.vendor_id`, mirroring Shipping's/Inventory's established pattern
- [x] T018 [US4] Create `Modules/Order/App/Http/Controllers/Vendor/OrderController.php` (index/show/updateStatus), reusing `047-shipping-audit`'s `ensureVendorOwnsOrderItems`/`ensureVendorApproved` dual-scoping pattern
- [x] T019 [US4] Feature test: cross-vendor and cross-tenant order access returns 404; own-vendor access succeeds, in `Modules/Order/tests/Feature/VendorOrderScopingTest.php` (depends on T017-T018)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Vendor Buyer-PII Redaction

- [x] T020 [US5] Create `Modules/Order/App/Http/Resources/Vendor/Order/{OrderResource,OrderItemResource,OrderCollection}.php` — structurally omit `email`/`phone`, include only name + shipping address
- [x] T021 [US5] Feature test: serialized Vendor order/order-item response never contains an `email` or `phone` key, in `Modules/Order/tests/Feature/VendorOrderScopingTest.php` (depends on T020)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Immutable Financial Snapshot

- [x] T022 [US6] Confirm (via code review, no new code expected) that no `OrderService`/`OrderServiceInterface` method exposes any way to mutate `orders.subtotal/discount_total/tax_total/shipping_total/grand_total` or an `order_items` row's price fields after creation
- [x] T023 [US6] Feature test: attempting to call `updateStatus()` or `addNote()` never changes any total/price field, in `Modules/Order/tests/Feature/CheckoutServiceTest.php` (depends on T022)

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — RBAC and Surfaces

- [x] T024 [US7] Create `Modules/Order/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's documented permission keys (`orders.show/update_status/cancel/add_note/export`, tenant/vendor equivalents)
- [x] T025 [US7] Register all configs + bind `CheckoutServiceInterface`/`OrderServiceInterface` in `OrderServiceProvider`
- [x] T026 [US7] Create `Modules/Order/App/Http/Controllers/{Admin,Tenant,User}/OrderController.php` (Admin: read-only; Tenant: full management + notes + export; User: checkout + own orders + cancel) and wire all four `routes/*.php` files (replacing the empty Admin/Tenant/Vendor files and the stub User controller)
- [x] T027 [US7] Create `Modules/Order/App/Http/Requests/{Tenant,User}/Order/*Request.php` with `failedValidation()` overrides
- [x] T028 [US7] Create `Modules/Order/App/Http/Resources/{Admin,Tenant,User}/Order/{OrderResource,OrderItemResource,OrderCollection}.php`
- [x] T029 [US7] Feature test: guard + permission matrix (401/403) across all four surfaces, in `Modules/Order/tests/Feature/OrderControllerTest.php` (depends on T024-T028)

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [x] T030 [P] Run `./vendor/bin/pint` against all new `Modules/Order` files
- [x] T031 Run `specs/050-order/quickstart.md` scenarios 1–6 end-to-end
- [x] T032 Correct the stale "Scaffolded — stubs" status banner in `documentation/modules/order.md`; update its Business Feature Brief section to reflect the resolved vendor sub-order/PII/cancellation Clarifications (replacing the three now-answered Open Decisions)
- [x] T033 Update `specs/SPEC-KIT-BACKLOG.md` row for `050-order` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US2 (Phase 2)**: Foundational — the migration must exist before US1's checkout implementation and test can use it.
- **US1 (Phase 3)**: Depends on US2 (Phase 2). The largest, highest-value story — the core checkout flow.
- **US3 (Phase 4)**: Depends on US1 (needs a placed order to transition).
- **US4 (Phase 5)**: Depends on US1 (needs `OrderItem` rows to scope).
- **US5 (Phase 6)**: Depends on US4 (builds the Vendor resource alongside the Vendor controller).
- **US6 (Phase 7)**: Depends on US1/US3 (verifies no mutation path exists across both).
- **US7 (Phase 8)**: Depends on US1/US3/US4/US5 (wires the full surface once the underlying logic exists).
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US2 (idempotency foundation) → US1 (checkout orchestration) — the core value: a cart becomes a correct, atomic, immutable order.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (status state machine) → US4 (vendor scoping) → US5 (PII redaction) — validate with quickstart.md scenarios 3–5.
4. US6 (immutability verification) → US7 (full RBAC/surface wiring) — validate with quickstart.md scenario 6, then the full test suite.
