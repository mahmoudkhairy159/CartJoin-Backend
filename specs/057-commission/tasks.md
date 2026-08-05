# Tasks: Commission Module — Implementation

**Input**: Design documents from `/specs/057-commission/` (re-planned 2026-08-05)
**Prerequisites**: spec.md, plan.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included. This is net-new financial logic; Constitution Principle
VII requires coverage from day one, and `prompt.md` enumerates a minimum test
matrix that is reproduced faithfully below.

**Organization**: US1 Rule authoring · US2 Resolution · US3 Base & calculation ·
US4 Capture · US5 Reversal · US6 Manual adjustments · US7 Surfaces, settlement
& reporting.

**Format**: `[ID] [P?] [Story] Description` — `[P]` = parallelizable with its
neighbours (different files, no ordering dependency).

> ⚠ This task list **replaces** the previous 33-task list issued as GitHub
> issues #843–#875. Those issues describe a narrower engine (no product
> scope, no audit columns, no migrations, an event-less `calculate()`) and are
> now stale — see "Re-issue note" at the end.

---

## Phase 1: Setup and schema

- [ ] T001 Confirm branch `057-commission`, clean tree, and that `Modules/Refund`, `Modules/Order`, `Modules/Payment` are present and unmodified (`git status`, `php artisan module:list`)
- [ ] T002 Register `Modules/Commission/tests` as a testsuite in `phpunit.xml` (currently absent — tests would not run)
- [ ] T003 Create `Modules/Commission/lang/{en,ar}/app.php` with ACL group/permission names and domain error messages
- [ ] T004 [P] Migration 1 — `commission_rules`: add `product_id` (nullable, soft reference), indexes `(tenant_id, category_id)`, `(tenant_id, product_id)`, `(tenant_id, status, priority)`; working `down()`
- [ ] T005 [P] Migration 2 — `order_item_commissions`: add `commission_base_amount`, `commission_type`, `commission_value`, `commission_rule_id`, `resolution_source`, `resolution_trace` (json), `base_components` (json), `currency_id` (FK restrict), `status` (tinyint), `settled_at`; change `commission_percentage` to nullable; add `UNIQUE (tenant_id, order_item_id)` and indexes `(tenant_id, vendor_id, status)`, `(tenant_id, currency_id, created_at)`, `(commission_rule_id)`; working `down()`
- [ ] T006 [P] Migration 3 — `commission_adjustments`: add `order_id`, `order_item_id`, `refund_id`, `order_item_commission_id`, `type` (tinyint), `currency_id` (FK restrict), `metadata` (json); add `UNIQUE (refund_id, order_item_id)` and indexes `(tenant_id, vendor_id, created_at)`, `(order_item_commission_id)`, `(order_item_id)`; working `down()`
- [ ] T007 Create the seven backed enums in `App/Enums/` with the standard helper set — `CommissionRuleType`, `CommissionRuleStatus` (string-backed, cast existing ENUM columns), `CommissionRuleScope`, `CommissionResolutionSource`, `TaxTreatment` (string), `CommissionStatus`, `CommissionAdjustmentType` (int-backed)
- [ ] T008 Update the three models: `$fillable`, `$casts` (enums, `decimal:2`, `array` for json), relations (`orderItem`, `order`, `vendor`, `currency`, `rule`, `adjustments`, `commission`), and an `isSettled()` guard on `OrderItemCommission`
- [ ] T009 [P] Extend the three existing `Filters/` classes for the new columns (`scope`, `type`, `status`, `resolution_source`, `currency_id`, `refund_id`, date ranges)
- [ ] T010 [P] Create `Database/factories/` for the three models (tests need them; the directory is currently an empty `.gitkeep`)
- [ ] T011 Remove `App/Http/Controllers/User/CommissionController.php` and empty `routes/user-api.php` — no User surface exists in the doc or `prompt.md`
- [ ] T012 Extend `config/config.php` with the base/rounding policy block (`base.include_shipping` = false, `base.tax_treatment` = `exclusive`, `rounding` = `half_up`, `scale` = 2, `fixed_cap_at_base` = true, `default_percentage_fallback`)
- [ ] T013 Register `default_commission_percentage` (platform scope) in `Modules/Settings/config/settings_registry.php` — the registry's own documented extension point; **the only file touched outside Commission besides `phpunit.xml`**

**Checkpoint**: `php artisan module:migrate Commission` runs clean up and down; no other module modified.

---

## Phase 2: US1 — Rule authoring and integrity

**Goal**: A rule can only be created at exactly one valid, same-tenant scope, and can never be ambiguous.

- [ ] T014 [US1] `App/Exceptions/` — `AmbiguousCommissionRuleException`, `InvalidTenantRelationshipException`, `CommissionRuleInUseException` (with the conflicting/blocking ids on the exception)
- [ ] T015 [US1] `CommissionRuleRepository` extending `CustomBaseRepository` — scope-aware lookups, `activeForTenant()`, `lockCandidatesForScope()` (for the write-time ambiguity guard), `isReferencedByCommission()`
- [ ] T016 [US1] `CommissionRuleService` — create/update/activate/deactivate/delete with: exactly-one-scope validation, same-tenant reference validation, percentage/fixed bounds, transactional ambiguity guard under `lockForUpdate()`, and a referenced-rule delete block
- [ ] T017 [US1] `StoreCommissionRuleRequest` / `UpdateCommissionRuleRequest` (Tenant) with the mandatory `failedValidation()` override, tenant-scoped existence rules (never bare `exists`), and `tenant_id` injected from context
- [ ] T018 [US1] Unit test `CommissionRuleScopeTest` — every valid/invalid scope combination; percentage `> 100` rejected; negative `value` rejected
- [ ] T019 [US1] Feature test `CommissionRuleIntegrityTest` — foreign-tenant `vendor_id`/`product_id`/`category_id` rejected 422 without existence leak; duplicate active rule at the same scope+priority rejected; **concurrent** duplicate writes serialize and only one wins; deleting a referenced rule returns 409 while deactivation succeeds

**Checkpoint**: US1 complete — rules cannot be authored into an ambiguous or cross-tenant state.

---

## Phase 3: US2 — Deterministic rule resolution

**Goal**: One rate, one source, one trace — reproducibly.

- [ ] T020 [US2] `App/DTOs/ResolvedRate.php` (readonly: type, value, source, ruleId, priority, specificity, trace)
- [ ] T021 [US2] `App/Exceptions/CommissionConfigurationMissingException.php`
- [ ] T022 [US2] `CommissionRuleResolver` — single indexed query over the tenant's active rules; order by `priority DESC`, then specificity `product > category > vendor > tenant-wide`; tie on both ⇒ `AmbiguousCommissionRuleException`; falls through to `tenant_vendors.commission_percentage`, then `PlatformSettingServiceInterface::get('default_commission_percentage')`, then the config fallback; builds the trace for every tier consulted
- [ ] T023 [US2] Lazy, degrade-safe read of `PlatformSettingServiceInterface` (container resolution guarded — Settings may be unbound in a stripped install; fall through to config, never fatal)
- [ ] T024 [US2] Unit test `RuleResolutionPrecedenceTest` — product beats category beats vendor beats tenant-wide on equal priority; higher priority beats greater specificity; inactive rules ignored; another tenant's rules ignored; vendor-contract fallback; platform-default fallback; config fallback; `commission_percentage = 0.00` resolves to `0` (not an error); a fully absent chain raises `CommissionConfigurationMissingException`; an ambiguous pair raises `AmbiguousCommissionRuleException` naming both ids
- [ ] T025 [US2] Unit test `ResolutionTraceTest` — the trace records every tier with a reason and marks exactly one winner

**Checkpoint**: US2 complete — resolution is deterministic and self-documenting.

---

## Phase 4: US3 — Commission base and calculation

**Goal**: Money that is right, reproducible, and explainable.

- [ ] T026 [US3] `App/Support/CommissionMath.php` — `bcmath` helpers at scale 2 with half-up rounding and scale-4 intermediates, zero-denominator guards; mirrors `RefundService`'s house style
- [ ] T027 [US3] `App/Support/CommissionPolicy.php` — reads `include_shipping`, `tax_treatment` (`exclusive`/`inclusive`/`inherit` → `tenant_settings.tax_mode`), `fixed_cap_at_base`, scale/rounding
- [ ] T028 [US3] `App/DTOs/{CommissionBase,CalculatedCommission}.php` (readonly)
- [ ] T029 [US3] `CommissionBaseBuilder` — `line_gross = line_total`, `line_tax = tax_amount × quantity`, `line_net = line_gross − line_tax`, optional `shipping_share` (pro-rata on line net across the order's items, remainder to the last line by `order_items.id ASC`), assembled per policy; returns the components, not just the total
- [ ] T030 [US3] `CommissionCalculator` — percentage (`base × value ÷ 100`) and fixed (per item, capped at the non-negative base); zero/negative base ⇒ `0.00`; `UnsupportedCurrencyPrecisionException` when a currency needs a scale other than 2
- [ ] T031 [US3] Unit test `CommissionBaseBuilderTest` — tax exclusive (default), tax inclusive, `inherit` following `tenant_settings.tax_mode`; shipping disabled (default) and enabled with pro-rata + last-line remainder; zero-total line; discount already reflected in `line_total`
- [ ] T032 [US3] Unit test `CommissionCalculatorTest` — percentage, fixed, fixed cap at base, zero base, half-up rounding at the cent boundary, determinism across repeated runs, no float anywhere (assert string arithmetic)

**Checkpoint**: US3 complete — the engine computes correctly before anything writes to the database.

---

## Phase 5: US4 — Capture lifecycle

**Goal**: Exactly one immutable record per vendor-owned line, replay-proof.

- [ ] T033 [US4] `OrderItemCommissionRepository` — `findByOrderItem()`, `whereOwnedByVendor(int $vendorId, int $tenantId)` reusing the `order_items.product_id → products.vendor_id` hop from `RefundRepository`, `lockForReversal()`
- [ ] T034 [US4] `App/Exceptions/{DuplicateCommissionException,SettledCommissionMutationException}.php`
- [ ] T035 [US4] `CreateOrderItemCommissionAction` — derives vendor via the product hop, verifies item↔order↔tenant and vendor↔tenant, resolves, builds the base, calculates, persists the full snapshot (base components, rule snapshot, source, trace, currency, status `pending`) in a transaction; catches the unique-constraint violation and returns the existing row
- [ ] T036 [US4] `App/Events/OrderItemCommissionCreated.php` — scalar ids only, dispatched after commit
- [ ] T037 [US4] `OnOrderConfirmedListener` — subscribes to `Modules\Order\App\Events\OrderConfirmed`, `ShouldQueue` with `$afterCommit = true` (the event is dispatched inside `confirmOrder()`'s transaction), serializes the order id only, re-resolves tenant context from the order row, skips + logs items with no derivable vendor; registered in `EventServiceProvider`
- [ ] T038 [US4] Feature test `CommissionCaptureTest` — a confirmed multi-vendor order produces one row per vendor-owned line; a replayed `OrderConfirmed` produces no second row; the snapshot is unchanged after the rule is edited/deactivated; an item with a deleted product is skipped and logged without failing its siblings; a rolled-back transaction leaves no partial row
- [ ] T039 [US4] Feature test `CommissionCaptureIsolationTest` — an order item whose `tenant_id` disagrees with its order is rejected; a vendor not linked to the order's tenant is rejected; nothing is written across a tenant boundary

**Checkpoint**: US4 complete — capture is idempotent at the database level.

---

## Phase 6: US5 — Refund and return reversal

**Goal**: Append-only clawback that cannot over-reverse or double-apply.

- [ ] T040 [US5] `App/Exceptions/ReversalExceedsCommissionException.php`
- [ ] T041 [US5] `CommissionAdjustmentRepository` — `sumReversedFor(int $orderItemCommissionId)`, `existsForRefundItem(int $refundId, int $orderItemId)`, period/vendor aggregation scopes
- [ ] T042 [US5] `App/DTOs/ReversalPlan.php` (readonly) and `ReverseCommissionAction` — per `refund_items` row: `refunded_line_gross = amount + tax_amount`, `reversal = original.commission_amount × (refunded_line_gross ÷ original.gross_amount)` at scale 2 half-up, under `lockForUpdate()` on the commission row, capped at `commission_amount − already_reversed`; writes a negative `CommissionAdjustment` of type `refund`/`return` with full metadata; flips the commission to `reversed` when fully clawed back; **never** updates the original money columns
- [ ] T043 [US5] `App/Ports/RefundClawbackHandler.php` implementing `CommissionClawbackPortInterface::handle(Refund $refund): void` — bound to the container key **`commission.refund-clawback`**; opens **no** outer transaction (Refund already holds one) and defers events to after commit
- [ ] T044 [US5] `App/Events/CommissionReversed.php` — scalar ids only, after commit
- [ ] T045 [US5] Feature test `CommissionReversalTest` — full refund reverses 100%; partial refund reverses proportionally; multiple partial refunds accumulate to at most the original; a replayed refund creates no second adjustment (unique constraint); a rule change between capture and refund does not affect the reversal; the original row is byte-identical before/after
- [ ] T046 [US5] Feature test `CommissionReversalConcurrencyTest` — two concurrent reversals of the same commission serialize under the row lock and cannot jointly exceed the cap
- [ ] T047 [US5] Feature test `RefundPortIntegrationTest` — driving `RefundServiceInterface::markSucceeded()` and `settle()` end to end produces the adjustments; with the port unbound, Refund's existing catch still logs and proceeds (no regression in the shipped module); a return settled through `ReturnService` produces a `return`-typed adjustment

**Checkpoint**: US5 complete — Commission is wired into the shipped refund flow.

---

## Phase 7: US6 — Manual adjustments

**Goal**: Every off-cycle money movement has a reason and an owner.

- [ ] T048 [US6] `App/DTOs/CommissionAdjustmentData.php` (readonly) and `CreateCommissionAdjustmentAction` — non-zero amount, mandatory reason for `correction`/`goodwill`/`manual`, vendor↔tenant approval check, currency validation (and currency match when linked to a commission), actor morph from the authenticated principal, transactional, event after commit
- [ ] T049 [US6] `App/Events/CommissionAdjustmentCreated.php` — scalar ids only, after commit
- [ ] T050 [US6] `StoreCommissionAdjustmentRequest` (Tenant) and `StoreCommissionAdjustmentRequest` (Admin, with explicit `tenant_id`), both with `failedValidation()` overrides and system-only types (`refund`/`return`) rejected
- [ ] T051 [US6] Feature test `ManualAdjustmentTest` — missing reason 422; zero amount 422; system-only type 422; unapproved vendor 422 without existence leak; actor recorded; cross-tenant admin adjustment permitted only with the platform permission and audit-logged; a vendor principal is rejected on every write path

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Surfaces, settlement, reporting

**Goal**: Scoped visibility and a settlement contract SettlementPayout can consume.

- [ ] T052 [US7] `CommissionServiceInterface` + `CommissionService` façade (`resolveRate`, `preview`, `captureForOrder`, `captureForOrderItem`, `reverse`, `recordAdjustment`, `settlementTotals`, `markSettled`) — delegation only, no calculation logic
- [ ] T053 [US7] `CommissionPreviewService` — reuses the same resolver/builder/calculator; response flagged non-binding
- [ ] T054 [US7] `CommissionSettlementQuery` — pure-read aggregation for `(tenant, vendor, currency, from, to)`; `markSettled()` transitions `available → settled` with `settled_at`; a `settled` row rejects mutation with `SettledCommissionMutationException`
- [ ] T055 [US7] [P] Report queries — `CommissionByVendorQuery`, `CommissionByCategoryQuery`, `MarketplaceTakeRateQuery`, `ClawbackRatioQuery`, `VendorStatementQuery` (no controller-embedded SQL)
- [ ] T056 [US7] [P] `ExportVendorStatementJob` on the `exports` queue, dual-scoped to vendor + tenant
- [ ] T057 [US7] `config/{acl,tenant_acl,vendor_acl}.php` with the permission keys from contracts/api-contracts.md, wired to the `lang` keys from T003
- [ ] T058 [US7] `CommissionServiceProvider` — register configs (incl. the three ACL files), bind `CommissionServiceInterface`, bind the container key `commission.refund-clawback`, register the event listener
- [ ] T059 [US7] Tenant controllers + routes — `CommissionRuleController` (CRUD, activate/deactivate, delete-guard), `CommissionController` (list/show/preview/export), `CommissionAdjustmentController` (list/store); per-action permission middleware in routes **and** the constructor
- [ ] T060 [US7] Vendor controllers + routes — read-only `CommissionController` (index/show/rate/summary/export) and `CommissionAdjustmentController` (index), relying on the mounted `ResolveVendorTenantMiddleware`; no write routes
- [ ] T061 [US7] Admin controllers + routes — cross-tenant read-only commissions/rules/adjustments/reports plus the permissioned cross-tenant adjustment
- [ ] T062 [US7] [P] API Resources + Collections for all three surfaces (`Base…Resource` for nesting; `resolution_trace` withheld from the vendor surface)
- [ ] T063 [US7] Feature test `VendorScopingTest` — own-vendor reads succeed; another vendor's commission id returns **404**; an unapproved `X-Tenant-ID` returns 404 at the middleware, not a filtered-empty 200; no vendor write route exists
- [ ] T064 [US7] Feature test `CommissionAuthorizationTest` — 401 unauthenticated, 403 without permission, per surface and per action; a tenant admin cannot touch another tenant's rules/commissions/adjustments; guessed ids never leak cross-tenant data
- [ ] T065 [US7] Feature test `SettlementIntegrityTest` — the aggregate equals `SUM(commissions) + SUM(adjustments)` over the window; the query mutates nothing and is repeatable; `markSettled()` is idempotent; a settled row rejects mutation; a post-settlement correction lands as a compensating adjustment
- [ ] T066 [US7] Feature test `CommissionPreviewTest` — preview and a subsequent real capture with identical inputs return identical figures; the response is flagged non-binding

**Checkpoint**: US7 complete — Commission is consumable end to end.

---

## Phase 9: Polish, docs, and closeout

- [ ] T067 [P] `./vendor/bin/pint` across all new/modified `Modules/Commission` files
- [ ] T068 Run the full Commission suite (`php artisan test --testsuite=Commission`) plus `Refund`, `Order`, `Payment` suites to prove no regression in the modules Commission hooks into
- [ ] T069 Execute every `specs/057-commission/quickstart.md` scenario against a seeded local environment
- [ ] T070 Write `Modules/Commission/README.md` per `prompt.md`: architecture overview, rule precedence, base formula, rounding policy, shipping/tax configuration, lifecycle flows, endpoints, permissions, emitted/consumed events, settlement integration, worked full and partial refund examples, and the open business decisions
- [ ] T071 Correct `documentation/modules/commission.md` — namespace header (`Modules\Commission\App`), status banner, the `product_id`/precedence reconciliation, the real capture trigger (`OrderConfirmed`, not `OnOrderItemConfirmedListener`), the real refund port name, and the extended schema tables
- [ ] T072 Update `documentation/README.md`'s Module Status Matrix row for Commission
- [ ] T073 Update the `specs/SPEC-KIT-BACKLOG.md` Commission row: record this re-plan, mark issues #843–#875 stale, and set the stage back to `specced` pending a `/speckit.taskstoissues` re-run
- [ ] T074 [P] Add Commission endpoints to `documentation/postman/` collections (Tenant/Vendor/Admin) and verify with `_verify_routes.cjs`

---

## Dependencies & execution order

- **Phase 1 (Setup/schema)** — blocks everything. T004–T006 are parallel; T007–T010 depend on the migrations landing.
- **Phase 2 (US1)** — depends on Phase 1.
- **Phase 3 (US2)** — depends on Phase 1; can run alongside Phase 2 (different files), but its tests need US1's factories.
- **Phase 4 (US3)** — depends on Phase 1 only; fully parallelizable with Phases 2–3. **This is the highest-risk work; start it early.**
- **Phase 5 (US4)** — depends on US2 + US3.
- **Phase 6 (US5)** — depends on US4 (there must be a snapshot to reverse).
- **Phase 7 (US6)** — depends on Phase 1 + the adjustment repository from T041; otherwise independent of US4/US5.
- **Phase 8 (US7)** — depends on US1–US6.
- **Phase 9** — depends on everything.

## Implementation strategy

### MVP-first sequencing

1. **Phase 1** → **Phase 4 (US3)** → **Phase 3 (US2)**: get the engine provably correct in unit tests before a single row is written. Validate with quickstart scenarios 1–2.
2. **Phase 2 (US1)** → **Phase 5 (US4)**: rules can be authored safely and capture is idempotent. Validate with scenario 3. **STOP and review** — this is the point where real money starts being recorded.
3. **Phase 6 (US5)** → **Phase 7 (US6)**: the ledger closes the loop with the shipped refund flow. Validate with scenarios 4–5.
4. **Phase 8 (US7)** → **Phase 9**: surfaces, settlement, docs.

### Re-issue note

The previously issued GitHub issues **#843–#875** correspond to the
2026-07-10 task list and are superseded in scope, not merely renumbered:
they omit all three migrations, product-scoped rules, the resolution trace,
currency and settlement state, the `commission.refund-clawback` port, the
`OrderConfirmed` listener, and every concurrency requirement. Re-run
`/speckit.taskstoissues` for T001–T074 and close #843–#875 as superseded
before implementation begins.

`/speckit.implement` remains a **human-only** step per `CLAUDE.md`; nothing in
this list is executed by the agent.
