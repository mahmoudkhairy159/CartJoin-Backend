# Refund Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 052
> **Module**: `Modules/Refund/`

## Overview

Refund controls refund requests against a paid order — line-level amount
validation, gateway execution via `Payment` (051), webhook-confirmed state
(never trusting a synchronous gateway response), and a full status-history
audit trail. This spec implements it as the third module in this tier,
consuming `Payment`'s `PaymentGatewayInterface::refund()`.

## Problem / Current State

`Modules/Refund/` is the barest scaffold encountered in this rollout: the
four documented migrations (`refunds`, `refund_items`, `refund_events`,
`refund_status_history`) exist and match the doc's schema exactly, but there
are **no Eloquent models at all** (confirmed — no `App/Models/` directory
exists), no Filters, no Contracts/Services/Repositories, only one stub
`User/RefundController.php` and empty Admin/Tenant/Vendor route files.

**Dependency reality check**: the doc lists `Wallet`, `Commission`,
`Inventory`, `Return` (i.e. `OrderReturn`), and `AuditLog` as dependencies —
**none of these exist yet** in this rollout (`Wallet`/`Commission` are Tier 8,
not yet specced; `OrderReturn` is `053`, the next module in this tier;
`AuditLog` is Tier 9, not yet specced). This spec must therefore scope MVP
to what's actually buildable today — gateway refunds via `Payment`'s
already-specced `PaymentGatewayInterface::refund()`, full lifecycle/status
history, and vendor visibility — while treating store-credit refunds
(needs `Wallet`), commission clawback (needs `Commission`), and
inventory restock (needs `OrderReturn`/`Inventory` coordination) as lazy,
optional integration points that degrade gracefully when their producer
module doesn't exist yet, exactly matching the `FeatureUnavailableException`
pattern already established by `Cart` (045) and reused throughout this
rollout.

## Outcome

`Modules/Refund` gains Eloquent models, a full
Controller→Service→Repository→Contract stack across
Admin/Tenant/Vendor/User surfaces; a `RefundServiceInterface` that validates
refund amount against `captured_amount − SUM(prior successful refunds)`
using `bcmath`, executes gateway refunds through `Payment`'s
`PaymentGatewayInterface::refund()`, and only marks a refund `succeeded` via
a signature-verified webhook (never the synchronous gateway response); every
transition writes a `RefundStatusHistory` row; Vendor Admins can view (not
approve) refund requests touching their own order items.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Request a refund on own order, track status | Own orders |
| Tenant Admin | `tenant-api` | Approve/deny/execute refunds, goodwill refunds | Own tenant |
| Vendor Admin | `vendor-api` | View refund requests touching own order items | Own vendor + current tenant |
| Platform Admin | `admin-api` | Cross-tenant dispute oversight | All tenants |

## User Stories

- As a **Customer**, I want to request a refund for specific order lines, not the whole order, so that one bad item doesn't force refunding everything I kept.
- As a **Tenant Admin**, I want refund amount validated against what's actually still refundable, so that a mistaken or malicious double-refund is impossible.
- As a **Tenant Admin**, I want a gateway refund's success to come only from the gateway's own webhook, so that a client-visible "success" response can never be trusted as the source of truth.
- As a **Vendor Admin**, I want visibility into refund requests touching my own order items, so that I'm not blindsided by a chargeback-adjacent event.

## Functional Requirements

### Refund Amount Validation

**REQ-052-001**: A refund request's total amount must never exceed
`captured_amount − SUM(prior successful refunds)` for the referenced order
(and, for line-level requests, per `OrderItem`), computed with `bcmath`.
- Acceptance: A refund request exceeding the remaining refundable amount is
  rejected with a clear error before any gateway call is made; two
  concurrent refund requests against the same order never together exceed
  the captured amount.

### Gateway Refund Execution

**REQ-052-002**: `RefundService::process()` calls
`Payment`'s (051) `PaymentGatewayInterface::refund()` with an idempotency
key derived from the refund's own id; the refund is marked `succeeded` or
`failed` **only** when a signature-verified webhook confirms it — the
synchronous gateway API response is never trusted for state, matching the
same rule already established for Payment itself (051).
- Acceptance: A gateway call that returns an immediate "success" response
  does not itself mark the refund `succeeded`; only the corresponding
  webhook does.

### Vendor Visibility

**REQ-052-003**: A Vendor Admin can list and view refund requests touching
their own order items, scoped to their active (approved) tenant workspace —
read-only in this MVP (no approve/deny action).
- Acceptance: A Vendor Admin's refund list/detail endpoints return 404 for
  any refund with no line items belonging to their own vendor in the
  resolved tenant, reusing the established dual-scoping pattern
  (`047`/`049`/`050`) rather than a new implementation.

### Status History Audit Trail

**REQ-052-004**: Every refund status transition writes a
`RefundStatusHistory` row (from/to/actor/comment) — the audit trail a
dispute mediator relies on.
- Acceptance: `pending → {succeeded, failed}` are the only two transitions
  in this MVP (no approval workflow, per Clarifications); every transition
  is recorded before any downstream effect (notification, etc.) fires.

### Graceful Degradation for Unbuilt Dependencies

**REQ-052-005**: Store-credit refunds (would call `Wallet`'s
`WalletServiceInterface::credit()`), commission clawback (would call
`Commission`'s `CommissionServiceInterface::reverse()`), and inventory
restock coordination (would call `Inventory` via `OrderReturn`) are each
resolved lazily via the container; a missing binding raises
`FeatureUnavailableException` rather than crashing the refund flow.
`method: wallet` is a valid, accepted value in the refund-request
FormRequest (so the API contract doesn't need to change once `Wallet`
ships) — it fails cleanly at the service layer today, not at validation.
- Acceptance: Requesting a `method: wallet` refund today (before `Wallet`
  exists) passes validation and returns a clear "feature unavailable" error
  from the service layer, not a 422 validation error and not a 500; gateway
  (`method: gateway`) refunds work fully independent of any of these three
  bindings existing.

## Compliance Gaps

> IMPLEMENT spec — no code exists yet (not even models); this section lists
> doc-vs-reality dependency gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc lists `Wallet`, `Commission`, `AuditLog`, `Return` (OrderReturn) as dependencies — none exist yet in this rollout | `documentation/modules/refund.md` vs. actual module inventory | Resolved via Clarifications + REQ-052-005 |
| No `RefundStatus` backed enum exists (no models exist at all yet) | Constitution Principle III | N/A — addressed as part of this from-scratch build |

## Success Criteria

- A refund can never be approved or executed for more than the remaining refundable amount on an order.
- A refund's state is always webhook-confirmed, never inferred from a synchronous gateway call.
- A Vendor Admin's refund visibility never crosses vendor or tenant boundaries.
- Requesting a not-yet-available refund method (wallet) fails cleanly, never with a 500.

## Tenant Isolation Rules

- `refunds`, `refund_items`, `refund_events`, `refund_status_history` are all
  scoped to a single tenant via their own `tenant_id` column; `tenant_id` is
  always resolved from context, never the request body.
- Vendor-guard refund visibility is dual-scoped (`vendor_id` derived via
  join through `refund_items.order_item_id → order_items.variant_id →
  product_variants.product_id → products.vendor_id`, + resolved `tenant_id`
  + the tenant–vendor `approved` link), mirroring the pattern already
  established in `047`/`049`/`050` rather than reinventing it.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Refund` | A refund request/execution record against an order | Yes |
| `RefundItem` | Per-order-item refund allocation | Yes (via parent) |
| `RefundEvent` | Raw gateway webhook event log for this refund | Yes (via parent) |
| `RefundStatusHistory` | Append-only status transition audit log | Yes (via parent) |

## Reference Modules

- `Payment` (`051-payment`) — the `PaymentGatewayInterface::refund()` contract this spec calls, and the webhook-is-sole-truth pattern REQ-052-002 mirrors exactly.
- `Cart` (`045-cart-audit`) — the `FeatureUnavailableException` lazy-port pattern REQ-052-005 reuses for the three not-yet-existing integrations.
- `Order` (`050-order`) / `Shipping` (`047-shipping-audit`) / `Inventory` (`049-inventory-audit`) — the Vendor dual-scoping pattern REQ-052-003 reuses.

## Documentation Sources

- `documentation/modules/refund.md`
- `.specify/memory/constitution.md`
- `specs/051-payment/spec.md` (the gateway-refund contract this spec consumes)
- `specs/050-order/spec.md` (the Order this refund's `order_id` references)

## Edge Cases

- A gateway refund's webhook never arrives (network issue on the provider's side) — the doc's own risk note requires a scheduled reconciliation job to poll and retry, then flag for manual review after N attempts; this is noted as a near-term follow-up (see Out of Scope) rather than built in this initial pass, since it requires a new scheduled job with its own retry/backoff design.
- Two concurrent refund requests against the same order together exceed the captured amount — REQ-052-001's validation must be enforced with the same transaction+lock rigor as Inventory's/Cart's own established concurrency-safety precedents, not just a pre-save check.
- A refund is requested before the underlying payment has actually settled (gateway distinguishes void vs. refund) — out of scope for this MVP; flagged as a doc-documented risk, not resolved here.

## Assumptions

- Per Clarifications, this MVP implements only `method: gateway` refunds fully; `method: wallet` is defined in the request contract (so the API shape doesn't need to change later) but always resolves to `FeatureUnavailableException` until `Wallet` (Tier 8) exists.
- No approval workflow exists in this MVP (`pending → {succeeded, failed}` only, no `approved`/`rejected` intermediate states) — the doc's own TODO ("Add refund reason taxonomy and approval workflow") is explicitly deferred, matching the doc's own open-TODO framing rather than inventing a workflow ahead of that decision being made.
- The doc's Open Decision #1 (vendor response window) and #2 (who funds goodwill refunds) don't block this MVP's scope, since Vendor Admins are read-only in this pass (no response action to have a window for) and goodwill-refund funding is a settlement/accounting question belonging to `SettlementPayout` (058, Tier 8), not this module.
- A scheduled reconciliation job for stuck `pending` refunds (the doc's own risk mitigation) is flagged as a near-term follow-up, not built in this pass — see Out of Scope.

## Dependencies

- **Requires**: `Payment` (051, this same tier — supplies `PaymentGatewayInterface::refund()`), `Order` (050, this same tier).
- **Enables**: `OrderReturn` (053, next in this tier) will consume this module's `RefundServiceInterface` to trigger refunds from an approved return.

## Out of Scope

- Store-credit (`method: wallet`) refunds' actual execution — defined in the contract shape but not functional until `Wallet` exists (Tier 8).
- Commission clawback and inventory-restock coordination — lazy ports only, real implementation waits on `Commission` (Tier 8) and `OrderReturn` (053).
- A scheduled reconciliation job for stuck `pending` refunds — flagged as a near-term follow-up per Assumptions, not built here.
- Refund approval workflow, reason taxonomy, and vendor response windows — all explicitly deferred per the doc's own open TODOs/decisions.

## Clarifications

### Session 2026-07-10

- Q: Should `method: wallet` be accepted by request validation and fail at the service layer (stable API contract), or rejected at validation until Wallet exists? → A: Accept `method: wallet` in validation, fail at the service layer with a clear "feature unavailable" error (stable API contract, matches Cart's established lazy-port pattern)
