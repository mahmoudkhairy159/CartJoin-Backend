# OrderReturn Module — Implementation

> **Status**: Implemented, with optional like-for-like exchanges
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 053
> **Module**: `Modules/OrderReturn/`

## Revision History

| Date | Change |
|---|---|
| 2026-07-10 | Original spec. |
| 2026-08-03 | Amended after a comparative review of the Edge platform's money stack: REQ-053-005 rewritten to consume `052`'s allocation rather than a raw amount; added REQ-053-007 (preview) and REQ-053-008 (non-atomic restock/refund boundary); restocking-fee policy recorded as a deferred open decision. |
| 2026-08-04 | **Rebuilt against the implemented codebase.** `Order` (050), `Payment` (051), `Refund` (052) and `Inventory` (049) are now real, bound code — the lazy-port treatment of Refund is dropped. Four schema-vs-spec gaps found by reading the actual tables are now resolved as explicit requirements: no `orders.delivered_at` (REQ-053-010), no product returnable flag (REQ-053-011), no vendor-recommendation column (REQ-053-003), no transition-audit table (REQ-053-002). Added REQ-053-009 (over-return quantity guard), REQ-053-012 (reverse-logistics tracking), REQ-053-013 (enum storage convention). |

## Overview

OrderReturn manages the post-delivery return/RMA lifecycle — eligibility
check, tenant approval, physical return tracking, inspection-driven
restocking, refunds and exchanges. It is the last module in Tier 7 and the
one that closes the loop between `Order` (050), `Inventory` (049),
`Shipping` (047) and `Refund` (052).

## Problem / Current State (verified 2026-08-04 against the working tree)

`Modules/OrderReturn/` has three models, three filters and three migrations,
a stub `User/OrderReturnController` returning views, empty
`admin-api.php`/`tenant-api.php`/`vendor-api.php` route files, and nothing
else: no Contracts, Services, Repositories, Enums, Requests, Resources, ACL
config, lang files or tests.

Its dependencies, however, are no longer hypothetical:

| Dependency | State today | Consequence for this spec |
|---|---|---|
| `Inventory` (049) | Real, bound `InventoryServiceInterface` | Direct constructor injection — **but it exposes no restock/add-stock method**, so one must be added (REQ-053-004) |
| `Refund` (052) | Real, bound `RefundServiceInterface` | **Direct injection, not a lazy port** — the 2026-07-10 lazy-resolve decision is obsolete |
| `Order` (050) | Real `OrderServiceInterface`, `orders`/`order_items` tables | Order lookup + ownership scoping reuse it; **`orders` has no `delivered_at`** (REQ-053-010) |
| `Shipping` (047) | Real `shipments` table with `order_id`, `vendor_id`, `delivered_at` | The authoritative delivery date source (REQ-053-010) |
| `Product` (043) | Real `products` table with `vendor_id` | Vendor ownership hop; **no returnable flag exists** (REQ-053-011) |

**Doc-internal inconsistency (unchanged resolution)**: `documentation/modules/return.md`'s
main "Return Status Lifecycle" section
(`pending → approved → received → restocked → refunded`, with `rejected` and
`exchanged` branches) matches the migrated schema; the doc's separate
"Business Feature Brief" describes a different, differently-named machine
(`requested → … → resolved`) that matches neither. The main section and the
schema are authoritative; the Brief's wording is stale.

## Outcome

`Modules/OrderReturn` gains a full Controller→Service→Repository→Contract
stack across Admin/Tenant/Vendor/User surfaces; backed enums for every value
set; an eligibility check with specific, distinguishable reasons; an audited
status state machine; vendor-scoped advisory inspection; inspection-driven
restocking through Inventory's ledger; and refund triggering that delegates
every money decision to `Refund`. After the refund-only MVP, a separate
exchange action added zero-charge replacements for inspected items.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Check eligibility, preview, request a return within the window, submit return tracking, track status | Own orders |
| Tenant Admin | `tenant-api` | Approve/reject, receive and inspect, restock, trigger a refund or eligible exchange | Own tenant |
| Vendor Admin | `vendor-api` | Inspect own lines (condition/restock/advisory recommendation) | Own vendor + active approved tenant workspace |
| Platform Admin | `admin-api` | Cross-tenant read-only oversight | All tenants |

## User Stories

- As a **Customer**, I want to see whether my order is still returnable, and what I would get back, before I commit to a return.
- As a **Tenant Admin**, I want approving a return to be a distinct, auditable step from receiving and inspecting it, so fraud (approving something never actually returned) is structurally harder.
- As a **Vendor Admin**, I want to inspect and set the restock decision for my own returned lines, so my inventory reflects reality.
- As a **Tenant Admin**, I want restocking and refunding to be separate explicit actions, so a damaged item can be written off without refunding it alongside the good ones in the same request.

## Functional Requirements

### Return Eligibility

**REQ-053-001**: `ReturnServiceInterface::checkEligibility(Order $order, array $lines)`
evaluates, in order: order belongs to the resolved tenant and requesting
customer; order has actually been delivered; the return window has not
elapsed; each requested line belongs to the order; the line's product is
returnable; the requested quantity is available to return. It returns a
structured result carrying `eligible` plus a **specific reason code** per
failing line — never a generic rejection.
- Acceptance: an order past its window, a non-returnable line, and an
  over-quantity line each produce a distinct machine-readable reason code
  before any `ReturnRequest` row is created.

### Status State Machine

**REQ-053-002**: `ReturnService` allows only the transitions
`pending→{approved,rejected,cancelled,expired}`, `approved→{received,cancelled,expired}`,
`received→{restocked,exchanged}`, `restocked→{refunded,exchanged}`, plus the direct
`received→refunded` path for a return where **nothing qualifies for restock**
(all lines damaged/unusable or `restock=false`) — otherwise a write-off
return could never be refunded. Every other transition is rejected with a
422 before any write. Every allowed transition is performed under a row lock
and writes a `return_status_history` row (from, to, actor morph, comment,
timestamp).
- Acceptance: `pending→restocked` is rejected; every status a return has ever
  held is reconstructable from `return_status_history` with its actor.

### Vendor-Scoped Advisory Inspection

**REQ-053-003**: A Vendor Admin may set `condition`, `restock` and a
`vendor_recommendation` (`approve`/`reject`, new nullable column) plus
`inspection_notes` **only** on return lines whose retained order and
line ownership matches their own vendor within the resolved, approved
tenant workspace. The recommendation is advisory: a Vendor Admin action never
writes `ReturnRequest.status`.
- Acceptance: a vendor's action on a line they don't own 404s (never 403);
  a mixed-seller request is hidden from vendor workspaces. After any
  vendor inspection call the request's `status` is unchanged.

### Inspection-Driven Restocking

**REQ-053-004**: Only return items with `condition IN (new, good)` AND
`restock = true` AND `quantity_received > 0` are restocked. Restocking calls
`Inventory`'s `InventoryServiceInterface::restock()` — **a new method added
to Inventory in this feature**, since Inventory today exposes only
`reserve`/`release`/`confirm`/`applyAdjustment`/`transfer` and none of them
writes the `InventoryMovementType::RETURN` movement the module doc requires.
`restock()` atomically increments `on_hand` and writes one `RETURN` movement
referencing the `ReturnItem`. `OrderReturn` never touches
`inventory_balances` or `inventory_movements` itself.
- Acceptance: a `damaged`/`unusable`/`restock=false` line never increases
  `on_hand` even when other lines of the same request do; each restocked line
  produces exactly one `inventory_movements` row of type `return` referencing
  that `ReturnItem`; re-running `restock()` on an already-restocked request is
  a no-op (idempotent), not a double credit.

### Refund Triggering

**REQ-053-005**: `ReturnService::issueRefund(ReturnRequest $return, ReturnRefundMethod $method, object $actor)`
takes **no money amount**. It builds `{order_item_id, quantity}` pairs from
the *inspected* (`quantity_received`) quantities of accepted lines, asks
`Refund` for those lines' refundable balance
(`RefundServiceInterface::refundableBalanceForLines()` — promoted onto the
interface in this feature; it is already a public method of `RefundService`),
and passes that figure straight back into
`RefundServiceInterface::initiate()`. Allocation across payment legs,
tax split, headroom validation and manual-gateway handling stay entirely in
`052`.
- Acceptance: `grep -rn "bcadd\|bcmul\|bcsub\|bcdiv" Modules/OrderReturn` returns
  nothing; `issueRefund()`'s signature exposes no way to pass an amount; a
  partially-damaged return refunds exactly the accepted inspected quantities;
  a quantity beyond the line's remaining refundable quantity is capped/rejected
  by `052`'s own validation, not by a duplicate check here.

### Return Preview

**REQ-053-007**: `ReturnServiceInterface::preview(Order $order, array $lines)`
composes `checkEligibility()` with `Refund`'s `preview()` and is exposed at
`POST /api/user/v1/orders/{order}/returns/preview`. It writes nothing.
- Acceptance: the endpoint creates no `ReturnRequest` and no refund; its
  refund figure equals what `issueRefund()` produces for the same lines and
  quantities; an ineligible request returns the eligibility verdict with its
  reason codes and no money section.

### Non-Atomic Restock and Refund

**REQ-053-008**: Restock and refund are separate explicit actions and neither
wraps `Refund`'s external dispatch in a local transaction. The status write
that follows a successful `initiate()` happens after that call returns; if it
fails, a `Log::critical` reconciliation incident carrying the return id and
the refund ids is raised — the refund is never reversed and inventory is
never silently un-restocked.
- Acceptance: a forced failure after a successful dispatch leaves the refund
  rows and inventory movements intact and emits one `critical` log entry.

### Over-Return Quantity Guard

**REQ-053-009** *(new 2026-08-04)*: A line may never be returned for more
units than `order_items.quantity` minus the units already claimed by that
line's other **non-rejected** return requests. This is a *unit* guard, not a
money guard — `052` validates money, and money alone cannot stop a customer
opening three separate returns for the same single unit before any of them
refunds.
- Acceptance: two sequential return requests for the same line cannot together
  exceed the line's ordered quantity; a rejected earlier request frees its
  units again.

### Delivery Date Resolution

**REQ-053-010** *(new 2026-08-04)*: `orders` has no `delivered_at`. The return
window is measured from the delivery date resolved, in order, from:
(1) the latest `shipments.delivered_at` for the order (Shipping, 047);
(2) the `order_status_history` row transitioning the order to `delivered`;
(3) otherwise the order is **not** delivered and is ineligible with reason
`order_not_delivered`. The resolution lives in one
`ReturnPolicyService::resolveDeliveredAt(Order): ?CarbonInterface` method.
- Acceptance: an order with a delivered shipment is eligible; an order marked
  delivered only via status history is eligible from that timestamp; an
  undelivered order is rejected with `order_not_delivered`, never with a
  window-expiry reason.

### Product Returnability

**REQ-053-011** *(new 2026-08-04)*: No returnable flag exists anywhere in the
catalogue today. This feature adds `products.is_returnable`
(boolean, default `true`, indexed with nothing — read by id) via an
OrderReturn-owned migration, mirroring the precedent of `Refund` adding its
own cache columns to `orders`/`order_items`. `checkEligibility()` rejects a
line whose product is flagged non-returnable with reason
`product_not_returnable`.
- Acceptance: flipping `is_returnable` to false on a product makes exactly
  that line ineligible, leaving the order's other lines returnable.

### Reverse-Logistics Tracking

**REQ-053-012** *(new 2026-08-04)*: The customer records how they shipped the
goods back via `POST /api/user/v1/returns/{return}/shipment`
(`carrier`, `tracking_number`, `tracking_url`, `shipped_at`), allowed only
while the return is `approved`. Marking a return `received` stamps
`return_shipments.received_at` and `return_requests.received_at`.
- Acceptance: a shipment cannot be attached to a `pending` or `rejected`
  return; `mark-received` on a return with no shipment still succeeds (the
  customer may have handed the goods back in person).

### Return Window Configuration

**REQ-053-006**: The return window in days is read through
`ReturnPolicyServiceInterface::getReturnWindowDays(int $tenantId): int`,
which today returns `config('orderreturn.return_window_days', 14)` and
ignores `$tenantId`. The parameter exists so a per-tenant `Settings` (032)
value can replace the config read later without touching a single caller.
- Acceptance: every eligibility check reads the window through that one
  method; no other file reads the config key.

### Enum Storage Convention

**REQ-053-013** *(new 2026-08-04)*: `return_requests.status`,
`return_requests.refund_method`, `return_items.condition` and
`return_items.vendor_recommendation` are stored as `unsignedTinyInteger`
columns backed by int-backed PHP enums, matching the project's most recent
decision (`8ef62df ♻️ refactor(refund): store RefundStatus as tinyint 1-4`)
and the dominant convention across the codebase (Inventory, Shipping,
Product, Cms, Promotion). The module's migrations are edited in place — the
tables have never shipped — exactly as `Refund`'s create-migration was.
- Acceptance: no `enum(...)` string column remains in the module; API
  responses expose both the raw value and a translated `*_label`.

### Like-for-like exchanges

**REQ-053-014**: With `RETURN_EXCHANGES_ENABLED=true` (off by default),
tenant staff with `returns.exchange` can submit a reason of 10–1,000 characters
to `POST /api/tenant/v1/returns/{return}/exchange`. A received or restocked
return must be eligible for exchange and free of competing refunds.
The replacement uses the original buyer, seller, variants and inspected
quantities. It has its own shipping history, zero charge and no new invoice.

Checkout and replacement placement use `InventoryLocationServiceInterface::forOrder`.
The selected active location and its branch are saved on the new order.
A seller with branch restrictions needs an active branch with `can_fulfill`.
Stock access alone cannot authorize shipment. If no permitted location exists
or its stock is insufficient, the API returns 422 and the return, order and
stock remain unchanged. Retrying a completed exchange returns the same
replacement without consuming more stock.

Regression coverage lives in `Modules/OrderReturn/Tests/Feature/ReturnExchangeTest.php`
and `Modules/Inventory/Tests/Feature/OrderFulfillmentLocationTest.php`.

## Success Criteria

- An ineligible return is rejected with a specific reason code before any row is created.
- No status transition outside the documented graph ever succeeds, and every one that does is attributable to an actor.
- Restocking only ever increases stock for genuinely restockable inspected items, exactly once.
- A Vendor Admin's visibility and actions never cross vendor or tenant boundaries, and never move a request's status.
- `OrderReturn` contains no money arithmetic at all.
- The same units can never be returned twice.
- What a customer is shown in a preview is what they get back.

## Tenant Isolation Rules

- `return_requests.tenant_id` is always resolved from context (authenticated claim for tenant/user surfaces; validated `X-Tenant-ID` for vendor) — never from the body. `return_items`/`return_shipments`/`return_status_history` scope through the parent.
- Cross-tenant and cross-vendor access returns **404, not 403**.
- Vendor scoping checks the approved workspace and frozen `orders.vendor_id`
  and `order_items.vendor_id` for the resolved tenant. Later changes to catalog
  ownership cannot transfer a return to another seller.
- `return_number` is unique per tenant: `{TENANT_CODE}-RTN-{YYYYMM}-{SEQ}`,
  generated inside the creating transaction and retried once on the unique
  index collision.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ReturnRequest` | A return/RMA authorization against an order | Yes |
| `ReturnItem` | Per-order-line return allocation + inspection result | Via parent |
| `ReturnShipment` | Reverse-logistics tracking for the physical return | Via parent |
| `ReturnStatusHistory` | Append-only transition audit (new table) | Yes |

## Reference Modules

- `Refund` (`052-refund`) — allocation, preview, headroom. Directly injected; its `RefundServiceInterface`, its controller/resource shape, its `RefundStatusHistory` table and its tinyint enum convention are all copied rather than re-invented.
- `Inventory` (`049-inventory-audit`) — the stock ledger; gains `restock()` here.
- `Order` (`050-order`) / `Shipping` (`047-shipping-audit`) — order lookup, delivery date, and the vendor dual-scoping pattern.

## Documentation Sources

- `documentation/modules/return.md`, `documentation/business-rules.md`, `documentation/planning/14-reviews-returns.md`
- `.specify/memory/constitution.md`
- `specs/052-refund/spec.md`, `specs/049-inventory-audit/spec.md`

## Edge Cases

- **Cross-vendor return**: a mixed-seller request is unavailable to vendors and cannot be exchanged as one seller's order.
- **Nothing restockable**: all lines damaged → `received→refunded` directly (REQ-053-002), with no inventory movement at all.
- **Received but never inspected**: stays in `received`; a reconciliation sweep is a deliberate follow-up, matching Refund's own deferred stuck-refund job.
- **Exchange**: a rejected order, line, address or transition write rolls back the replacement, reservations and stock movements.
- **Manual-gateway refund**: `initiate()` may return `manual_pending` legs; the return reaches `refunded` only when every leg is settled, and the pending settlement is visible on the tenant resource, never silent.

## Assumptions

- Exchanges are opt-in and separate from the refund action.
- **No restocking or cancellation fee**: the refund is the full inspected line value including tax. Deferred, not rejected — recorded as Open decision #3 in `documentation/modules/return.md` with the Edge platform's tiered working-days `CancellationPolicy` as prior art. Three product questions block it (per tenant / category / reason code; reference date = delivery or request; reduces the refund or becomes a separate charge line needing `Invoice`). A future policy returning a `refundable_ratio` scales the amount handed to `initiate()` without changing any signature defined here.
- Return-shipping cost liability (Open decision #1) is not encoded; `ReturnShipment` records the carrier/tracking regardless of who paid.
- The eligibility/preview results are plain typed arrays, not DTO classes — matching `RefundService::preview()`'s established shape rather than introducing a DTO convention this codebase does not use for service results.

## Dependencies

- **Requires**: `Order` (050), `Payment` (051), `Refund` (052), `Inventory` (049), `Shipping` (047), `Product` (043) — all implemented.
- **Modifies (cross-module, deliberate)**: `Inventory` gains `restock()`; `Refund`'s interface gains the already-public `refundableBalanceForLines()`; `products` gains `is_returnable`.
- **Enables**: closes Tier 7.

## Out of Scope

- Exchanges for a different variant or seller, and price-difference collection.
- Per-tenant return window from `Settings` (032, unbuilt).
- Return-shipping cost liability policy.
- Restocking / cancellation fee policy.
- Fraud detection (photo evidence, serial checks) — Phase 2.
- Refund allocation, headroom, payment selection, tax splitting — all `052`.

## Clarifications

### Session 2026-07-10

- Q: Is a Vendor Admin's approve/reject on their own lines binding? → A: No — Tenant Admin approval is authoritative; vendor input is advisory, recorded and visible.

### Session 2026-08-03 (amendment)

- Q: Should this module ever compute or accept a refund amount? → A: No. It passes inspected lines and quantities; `Refund` derives the money.
- Q: Should the customer see the refund figure before committing? → A: Yes — REQ-053-007's preview, composed from `052`'s preview.
- Q: Should restock and refund share one transaction? → A: No — same reasoning as `052`'s REQ-052-009.

### Session 2026-08-04 (rebuild)

- Q: `Refund`'s real `initiate()` requires a `string $amount`, but REQ-053-005 forbids this module computing money. How is the amount produced without either duplicating math or accepting a caller-supplied figure? → A: Promote `RefundService::refundableBalanceForLines()` (already public, already the exact function `preview()` and `initiate()` use internally) onto `RefundServiceInterface`, and let `OrderReturn` pass its `total_balance` straight back into `initiate()`. The number is computed by `052`, in `052`, once.
- Q: `Inventory` has no add-stock method and the doc demands a `type = return` movement. Add one to Inventory, or write the movement from OrderReturn? → A: Add `restock()` to Inventory. The ledger belongs to Inventory; a second module writing `inventory_movements` is exactly the duplicated-bookkeeping REQ-053-004 forbids.
- Q: There is no `orders.delivered_at` and no product returnable flag. → A: Resolve delivery from Shipping with a status-history fallback (REQ-053-010); add `products.is_returnable` in an OrderReturn-owned migration (REQ-053-011), following Refund's precedent for cross-module cache/flag columns.
- Q: What stops a customer returning the same unit via three separate requests? → A: REQ-053-009's unit guard. Money headroom in `052` is not sufficient — it only binds once a refund exists.
