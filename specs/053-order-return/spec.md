# OrderReturn Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 053
> **Module**: `Modules/OrderReturn/`

## Overview

OrderReturn manages the post-delivery return/RMA lifecycle — eligibility
check, tenant approval, physical return tracking, inspection-driven
restocking, and refund triggering. It is the final module in this tier,
consuming `Order` (050), `Inventory` (049, already real), and `Refund` (052).

## Problem / Current State

`Modules/OrderReturn/` has models, filters, and migrations (matching the
doc's schema exactly), but no Contracts/Services/Repositories/ACL/Requests/
Resources, and only a stub `User/OrderReturnController.php` (view-returning
placeholders). Empty Admin/Tenant/Vendor route files.

**Doc-internal inconsistency found and resolved**: the doc's main "Return
Status Lifecycle" section defines `status` as
`pending → approved → received → restocked → refunded` (with `rejected` and
`exchanged` branches) — this matches the actual migrated `return_requests.status`
enum exactly. The doc's own separate "Business Feature Brief" section
describes a *different*, differently-named state machine
(`requested → approved → in_transit → received → inspected → resolved`)
that matches neither the schema nor the main section. This spec treats the
main section (and the real schema) as authoritative; the Brief's state
machine is aspirational/stale wording, not a second requirement to satisfy.

**Dependency reality**: `Order` (050) and `Refund` (052) are specced in this
same tier but not yet implemented (per this rollout's human-run
`/speckit.implement` rule); `Inventory` (049) is already real, audited code.
This spec's restock step calls Inventory's real, already-correct
`InventoryServiceInterface` directly; its refund-trigger step consumes
`Refund`'s (052) `RefundServiceInterface` (specced, not yet built) —
consistent with how `Refund` itself consumed `Payment`'s specced interface.

## Outcome

`Modules/OrderReturn` gains a full Controller→Service→Repository→Contract
stack across Admin/Tenant/Vendor/User surfaces; a `ReturnServiceInterface`
implementing eligibility checking (return window + non-returnable category),
the documented status state machine, vendor-scoped approval/inspection on
own order lines, inspection-driven restocking via `InventoryServiceInterface`,
and refund-triggering via `Refund`'s `RefundServiceInterface` — refund-only
in this MVP, per the doc's own recommendation on its exchange/replacement
open decision.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Check eligibility, request return within window, track status | Own orders |
| Tenant Admin | `tenant-api` | Approve/reject, mark received, restock, refund | Own tenant |
| Vendor Admin | `vendor-api` | Approve/inspect returns on own sub-order lines, set restock decision | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Cross-tenant dispute oversight | All tenants |

## User Stories

- As a **Customer**, I want to see clearly whether my order is still returnable before I request one, so that I don't waste effort on an ineligible request.
- As a **Tenant Admin**, I want approving a return to be a distinct, auditable step from receiving and inspecting it, so that fraud (approving something never actually returned) is structurally harder.
- As a **Vendor Admin**, I want to inspect and set the restock decision for my own returned lines, so that my inventory numbers reflect reality, not a blanket assumption.
- As a **Tenant Admin**, I want restocking and refunding to be separate, explicit actions, so that a damaged item can be written off without triggering a refund for the good ones in the same request.

## Functional Requirements

### Return Eligibility

**REQ-053-001**: `ReturnServiceInterface::checkEligibility()` evaluates a
return request against the tenant's configured return window (measured
from `Order.delivered_at`, per REQ-053-006's resolution) and each line's
product-level returnable flag, returning a clear eligible/ineligible result
with a specific reason — never a generic rejection.
- Acceptance: An order past its return window, or a line whose product is
  flagged non-returnable, is rejected with a specific, distinguishable
  reason before a `ReturnRequest` is ever created.

### Status State Machine

**REQ-053-002**: `ReturnServiceInterface` only allows the exact transitions
in the schema-matching state machine
(`pending→{approved,rejected}`, `approved→received`,
`received→{restocked,exchanged}`, `restocked→refunded`); every other
transition is rejected before any write happens, and every allowed
transition writes an audit record (actor, timestamp).
- Acceptance: Attempting `pending→restocked` directly (skipping
  approval/receipt) is rejected; every allowed transition is traceable to
  a specific actor.

### Vendor-Scoped Approval and Inspection

**REQ-053-003**: A Vendor Admin can inspect (set condition/restock
decision) and record an approve/reject recommendation only for return lines
belonging to their own products, scoped to their active (approved) tenant
workspace. Per Clarifications, the Vendor Admin's recommendation is
advisory and recorded, but the `ReturnRequest`'s actual status transition
(`pending→approved`/`rejected`) only happens on Tenant Admin action — a
Vendor Admin's own action alone never transitions the request's status,
mirroring `050-order`'s own resolved cancellation-authority precedent
(Tenant Admin has final say on terminal decisions).
- Acceptance: A Vendor Admin's return-line actions return 404 for any line
  not belonging to their own vendor in the resolved tenant, reusing the
  dual-scoping pattern already established in `047`/`049`/`050`/`052`; a
  Vendor Admin's recorded recommendation is visible to the Tenant Admin but
  does not itself change `ReturnRequest.status`.

### Inspection-Driven Restocking

**REQ-053-004**: Only return items with `condition IN (new, good)` and
`restock = true` are actually restocked; restocking calls `Inventory`'s
(049) real `InventoryServiceInterface` to add stock, which itself writes an
`inventory_movements` entry — `OrderReturn` does not duplicate that
bookkeeping.
- Acceptance: A `damaged`/`unusable` item, or one explicitly marked
  `restock = false`, never increases `on_hand` even if the rest of the same
  return request is restocked.

### Refund Triggering

**REQ-053-005**: Once a return reaches `restocked` (or, for non-restockable
items, once inspection completes), the Tenant Admin can trigger a refund via
`Refund`'s (052) `RefundServiceInterface::initiate()` using the inspected
amount — never the originally-requested amount blindly.
- Acceptance: A partially-damaged return (some lines restocked, some
  written off) can still trigger a full refund for the inspected quantities
  that qualify, calling `Refund`'s existing amount-validation
  (`052-refund`'s REQ-052-001) rather than re-implementing it.

### Return Window Configuration

**REQ-053-006**: The return window (in days from delivery) is a per-tenant
configurable value; since no Settings-module-backed per-tenant value exists
yet in this rollout, this spec reads a module-level config default
(`orderreturn.return_window_days`) as an interim source, structured so a
future per-tenant override (once `Settings`, 032, is implemented) can
replace the config read without changing `checkEligibility()`'s own
signature.
- Acceptance: The default value is used consistently by every eligibility
  check; the read is isolated to one method so wiring a real per-tenant
  source later is a one-method change, not a spec-wide rewrite.

## Compliance Gaps

> IMPLEMENT spec — no code exists yet beyond models/migrations; this
> section lists doc-internal inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc's Business Feature Brief describes a different, non-schema-matching state machine than the doc's own main section and the actual migration | `documentation/modules/return.md` internal inconsistency | Resolved — main section/schema treated as authoritative |
| No `ReturnStatus`/`ReturnItemCondition`/`RefundMethod` backed enums exist despite the doc defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- An ineligible return request is rejected with a specific reason before any `ReturnRequest` row is created.
- No return status transition outside the documented graph ever succeeds.
- Restocking only ever increases stock for genuinely restockable, inspected-good items.
- A Vendor Admin's return visibility and actions never cross vendor or tenant boundaries.

## Tenant Isolation Rules

- `return_requests`, `return_items`, `return_shipments` are all scoped to a
  single tenant via `return_requests.tenant_id` (`return_items`/
  `return_shipments` scope via their parent); `tenant_id` is always resolved
  from context, never the request body.
- Vendor-guard return actions are dual-scoped (`vendor_id` derived via join
  through `return_items.order_item_id → order_items.variant_id →
  product_variants.product_id → products.vendor_id`, + resolved `tenant_id`
  + the tenant–vendor `approved` link), mirroring the pattern established in
  `047`/`049`/`050`/`052` rather than reinventing it.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ReturnRequest` | A return/RMA authorization against an order | Yes |
| `ReturnItem` | Per-order-item return allocation, inspection result | Yes (via parent) |
| `ReturnShipment` | Reverse-logistics tracking for the physical return | Yes (via parent) |

## Reference Modules

- `Refund` (`052-refund`) — the `RefundServiceInterface::initiate()` contract this spec's refund-trigger step consumes, and its own amount-validation this spec reuses rather than duplicating.
- `Inventory` (`049-inventory-audit`) — the real, already-correct `InventoryServiceInterface` this spec's restock step calls directly (not a lazy port — Inventory genuinely exists today).
- `Order` (`050-order`) / `Shipping` (`047-shipping-audit`) — the Vendor dual-scoping pattern REQ-053-003 reuses.

## Documentation Sources

- `documentation/modules/return.md`
- `.specify/memory/constitution.md`
- `specs/052-refund/spec.md` (the refund-trigger contract this spec consumes)
- `specs/049-inventory-audit/spec.md` (the real restock contract this spec consumes)

## Edge Cases

- A cross-vendor return request (lines from multiple vendors) — per the doc's own Marketplace scenario, each vendor only ever sees and acts on their own lines within the one `ReturnRequest`, not the whole request; the request itself is not split into separate rows (no schema supports that, and none is added here — matches this tier's established "no new sub-entity, scope via join" pattern from Order 050).
- An item is received but never inspected (stuck in `received`) — out of scope for this pass; a stuck-return reconciliation job would be a natural follow-up, mirroring Refund's own deferred reconciliation-job note.
- Exchange (`exchanged` status, `exchange_order_id`) — the schema already supports it, but per the doc's own recommended resolution to its exchange-vs-refund-only open decision, this MVP does not implement the exchange-order-creation flow; the status value and column exist for forward-compatibility only.

## Assumptions

- Per the doc's own recommendation on its Open Decision #2, this MVP is refund-only — no exchange/replacement order creation flow, even though the schema already has `exchanged`/`exchange_order_id` for future use.
- The doc's Open Decision #1 (who pays return shipping per reason) doesn't block this spec's scope — `ReturnShipment` already records `carrier`/`tracking_number` regardless of who arranged/paid for it; the payment-liability policy itself is an unresolved product decision this spec doesn't need to encode in order to build the tracking/inspection/restock/refund pipeline.
- REQ-053-006's config-based return window is an interim source, explicitly structured to be swapped for a real per-tenant `Settings` value later without a signature change — not a permanent design decision.

## Dependencies

- **Requires**: `Order` (050, this same tier), `Inventory` (049, already real), `Refund` (052, this same tier — supplies `RefundServiceInterface`).
- **Enables**: This is the final module in Tier 7; Tier 8 (Finance: Tax, BaseModule, Currency, Commission, SettlementPayout, Wallet, GiftCard, Loyalty) is next.

## Out of Scope

- Exchange/replacement order creation — schema-ready but not built, per the doc's own recommended MVP resolution.
- A real per-tenant return-window setting sourced from `Settings` (032, not yet implemented) — this spec uses a module-level config default instead, per REQ-053-006's interim design.
- Return-shipping cost liability policy (doc's own Open Decision #1) — not resolved or encoded here.
- Fraud detection (photo evidence, serial number checks) — explicitly Phase 2 per the doc's own Risks section.

## Clarifications

### Session 2026-07-10

- Q: Does a Vendor Admin's approve/reject action on their own return lines require Tenant Admin approval to take effect, or is it binding on its own? → A: Tenant Admin approval is authoritative and final; a Vendor Admin's action on their own lines is advisory (recorded, visible, but the request only actually transitions status on Tenant Admin approval)
