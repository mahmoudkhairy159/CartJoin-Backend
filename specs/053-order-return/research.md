# Research: OrderReturn Module Implementation

> **Rebuilt 2026-08-04.** The 2026-07-10 file's central decision (treat
> `Refund` as a not-yet-built lazy port) was correct when written and is now
> false: `Modules/Refund` is implemented and bound. Every decision below was
> re-derived by reading the current working tree, not the sibling specs.

## Decision: Refund is a hard dependency, injected directly

**Decision**: `ReturnService` constructor-injects `RefundServiceInterface`.
No `try/catch (BindingResolutionException)`, no `FeatureUnavailableException`.

**Rationale**: `RefundServiceProvider::registerServices()` binds
`RefundServiceInterface → RefundService` unconditionally, and the module is
enabled in `modules_statuses.json`. Defensive lazy resolution around a
binding that always exists is noise that hides a genuine misconfiguration.

**Alternatives considered**: keeping the lazy port "for symmetry with the
older spec" — rejected; a spec's job is to describe the system as it is.

## Decision: the refund amount is computed by Refund, in Refund

**Decision**: promote `RefundService::refundableBalanceForLines(Order, array $lines, bool $lock = false): array`
onto `RefundServiceInterface`, and have `ReturnService::issueRefund()` call it
and hand `['total_balance']` straight to `initiate()`.

**Rationale**: `initiate(Order $order, array $lines, string $amount, …)` needs
an amount — that is the real, shipped signature. REQ-053-005 forbids
`OrderReturn` computing one. The only way to satisfy both without changing
`052`'s semantics is to ask `052` for the number. `refundableBalanceForLines()`
is already public, already the exact routine `preview()` and `initiate()` use
internally, and already applies per-line quantity caps and remaining-balance
logic. Promoting it onto the interface is a pure widening — no implementation
changes, no behavioural change to `Refund`.

**Alternatives considered**:
- Adding an `initiateForLines()` overload to `Refund` that derives its own
  amount — a larger change to a module that was just audited and stabilised.
- Summing `line_total − refunded_amount` inside `OrderReturn` — the exact
  duplication REQ-053-005 exists to prevent; it would drift from `052`'s
  quantity-cap and tax-ratio rules within one release.

## Decision: Inventory gains `restock()`

**Decision**: add
`restock(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null, ?string $reason = null): void`
to `InventoryServiceInterface`/`InventoryService`. It increments `on_hand` in
one atomic statement and writes a single `InventoryMovementType::RETURN`
movement referencing the passed model.

**Rationale**: `documentation/modules/return.md` requires restocking to fire an
`inventory_movements` row of type `return`. Inventory's existing surface has
no path that produces one: `applyAdjustment()` writes `ADJUSTMENT_IN` and
requires an `InventoryAdjustment` aggregate; `releaseReservation()` moves
`reserved`, not `on_hand`. Writing the movement from `OrderReturn` would put
two modules in charge of one ledger.

**Alternatives considered**: modelling each restock as an
`InventoryAdjustment` — semantically wrong (an adjustment is a manual
correction, a return is a business event) and it mislabels every returned unit
in inventory reporting.

## Decision: delivery date resolution order

**Decision**: `shipments.delivered_at` (latest for the order) →
`order_status_history` row transitioning to `delivered` → not delivered.
Isolated in `ReturnPolicyService::resolveDeliveredAt()`.

**Rationale**: `orders` has no `delivered_at` column; `shipments` does, and
Shipping's `ShipmentService` stamps it on the `delivered` transition. The
status-history fallback covers orders marked delivered without a shipment row
(digital goods, in-person handover, back-office correction). Returning `null`
— rather than falling back to `placed_at` — keeps "not delivered yet" a
distinct, honest reason code instead of silently starting the clock at
purchase.

**Alternatives considered**: adding `orders.delivered_at` as a cache column —
a bigger cross-module write than this feature needs, and it would need
backfilling plus a new write path in Shipping to stay true.

## Decision: `products.is_returnable`, not a category blocklist

**Decision**: add a boolean `is_returnable` (default `true`) to `products` via
an OrderReturn-owned migration.

**Rationale**: the doc phrases the rule as "non-returnable categories", but
the enforcement point in every real catalogue is the product (hygiene items,
perishables, personalised goods sit inside otherwise-returnable categories).
A product flag is also the cheaper read — the eligibility check already loads
the order item's product for the vendor hop. Category-level defaults can later
populate the flag without changing this contract.

**Alternatives considered**: a `non_returnable_category_ids` config array —
untenanted, unmanageable from the admin UI, and wrong at line granularity.

## Decision: unit guard lives here, money guard lives in Refund

**Decision**: `ReturnService` enforces
`SUM(quantity_requested) over non-rejected returns + requested ≤ order_items.quantity`;
it never checks money.

**Rationale**: `052` binds money only once a refund row exists. Three return
requests for the same unit, none yet refunded, all pass every check `052`
makes. Units are `OrderReturn`'s own domain object and this is not money
arithmetic — it is integer counting of a thing this module owns.

## Decision: tinyint enum storage, migrations edited in place

**Decision**: int-backed enums stored as `unsignedTinyInteger`; the module's
own create-migrations are edited rather than amended.

**Rationale**: `8ef62df` made exactly this change to `refunds.status` and is
the most recent precedent; int-backed enums dominate the codebase (Inventory,
Shipping, Product, Cms, Promotion, SupportTicket…). The three return tables
have never been deployed, so an in-place edit is honest and leaves no
archaeology — the same call `Refund` made.

**Alternatives considered**: keeping the string `enum(...)` columns the doc
lists — they would be the only new string-enum columns in the tier and would
need a conversion migration the first time anyone noticed.

## Decision: plain arrays for service results, not DTO classes

**Decision**: `checkEligibility()` and `preview()` return typed arrays
(`array{eligible: bool, reasons: list<…>, …}`), wrapped by a Resource at the
edge.

**Rationale**: `RefundService::preview()` already returns an array wrapped by
`RefundPreviewResource`; the module layout lists a `DTOs/` folder but no
service in the commerce tier returns one. Matching the tier's actual shape
beats matching the folder listing.

## Decision: test scope

**Decision**: `ReturnEligibilityTest` (window, undelivered, non-returnable,
over-quantity, happy path), `ReturnStatusTransitionTest` (every allowed and
disallowed edge, history rows, write-off shortcut), `VendorReturnScopingTest`
(cross-vendor/cross-tenant 404, own-lines-only, advisory-only),
`ReturnRestockTest` (qualifying vs non-qualifying lines, movement type,
idempotency), `ReturnRefundTest` (delegation, inspected quantities, no local
math, manual-gateway pending).

**Rationale**: mirrors `Modules/Refund/tests`' shape; each class maps to one
requirement cluster so a failure names its requirement.
