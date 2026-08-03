# Refund Module — Implementation

> **Status**: Draft — **amended 2026-08-03** (see Revision History)
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 052
> **Module**: `Modules/Refund/`

## Revision History

| Date | Change |
|---|---|
| 2026-07-10 | Original spec. Refunds reach a terminal state only via a signature-verified webhook. |
| 2026-08-03 | **Amended after a comparative review of the Edge platform's money stack — this amendment fixes a blocking defect.** REQ-052-002 as originally written made the MVP unbuildable: it required webhook confirmation for a refund to become `succeeded`, while `051-payment`'s MVP had exactly one driver (COD), which has no webhook. Every refund would have been stuck `pending` forever. REQ-052-002 is now scoped to *online* gateways; manual gateways get a `manual_pending` status settled by an explicit tenant-admin action. Also added REQ-052-006 (allocation algorithm), REQ-052-007 (net/tax line split), REQ-052-008 (preview), REQ-052-009 (non-atomic dispatch), plus the schema in `data-model.md`. Existing requirement and task IDs are unchanged apart from REQ-052-002's rewrite; new work is appended (T031+) so the issued GitHub issues (#741–#770) stay valid. |

## Overview

Refund controls refund requests against a paid order — line-level amount
validation, allocation across the order's payments, execution via `Payment`
(051), and a full status-history audit trail. This spec implements it as the
third module in this tier, consuming `Payment`'s
`PaymentGatewayInterface::refund()` and `capabilities()`.

**A refund is confirmed by the authority appropriate to the gateway that took
the money**, mirroring `051`'s own two-kind model:

| Paying gateway kind | Path | Terminal via |
|---|---|---|
| **online** (`paymob`) | Gateway API call, then wait | `refund.succeeded` / `refund.failed` webhook — never the synchronous API response |
| **manual** (`cod`, `bank_transfer`) | Nothing to call. Row is committed `manual_pending` and the amount is reserved | An authenticated Tenant Admin settle action, with `settled_by` recorded |

A split-tender order can produce both kinds from a single refund request; each
leg is dispatched by its own payment's gateway.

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
| Tenant Admin | `tenant-api` | Preview, execute, and settle refunds; goodwill refunds | Own tenant |
| Ops / Finance | `tenant-api` | Move money out-of-band for manual refunds, then call the settle endpoint (`tenantPermission:refunds.settle`) | Own tenant |
| Vendor Admin | `vendor-api` | View refund requests touching own order items | Own vendor + current tenant |
| Platform Admin | `admin-api` | Cross-tenant dispute oversight | All tenants |

## User Stories

- As a **Customer**, I want to request a refund for specific order lines, not the whole order, so that one bad item doesn't force refunding everything I kept.
- As a **Tenant Admin**, I want refund amount validated against what's actually still refundable, so that a mistaken or malicious double-refund is impossible.
- As a **Tenant Admin**, I want a gateway refund's success to come only from the gateway's own webhook, so that a client-visible "success" response can never be trusted as the source of truth.
- As a **Vendor Admin**, I want visibility into refund requests touching my own order items, so that I'm not blindsided by a chargeback-adjacent event.

## Functional Requirements

### Refund Amount Validation

**REQ-052-001**: A refund request's total amount must never exceed the
remaining refundable headroom for the referenced order (and, for line-level
requests, per `OrderItem`), computed with `bcmath`. "Remaining" counts **all
non-failed** prior refunds — `pending` and `manual_pending` rows reserve their
amount, because an in-flight gateway call and an unsettled offline refund each
already have a claim on that money. Counting only `succeeded` refunds is the
bug this wording exists to prevent. The exact algorithm is REQ-052-006.
- Acceptance: A refund request exceeding the remaining refundable amount is
  rejected with a clear error before any gateway call is made; two
  concurrent refund requests against the same order never together exceed
  the captured amount; a second request issued while a first is still
  `pending` or `manual_pending` sees the reduced headroom, not the full
  captured amount.

### Refund Execution, by Gateway Kind

**REQ-052-002** *(rewritten 2026-08-03 — see Revision History)*:
`RefundService::process()` branches on the paying `Payment`'s driver
`capabilities()->kind` — never on a provider-name string:

- **Online** (`kind: online`): calls `PaymentGatewayInterface::refund()` with an
  idempotency key derived from the refund's own id. The refund is marked
  `succeeded` or `failed` **only** when a signature-verified webhook confirms
  it — the synchronous gateway API response is never trusted for state,
  matching the rule already established for Payment itself (051).
- **Manual** (`kind: manual`): there is no gateway to call and no webhook to
  wait for. The refund is committed `manual_pending` immediately, and its
  amount is reserved against the payment from that moment (REQ-052-006), so a
  second request cannot double-spend the same money while settlement is
  outstanding. It reaches `succeeded` only through
  `RefundServiceInterface::settle()`, invoked by a Tenant Admin holding
  `tenantPermission:refunds.settle`, which **must** persist `settled_at` and
  `settled_by` — the audit substitute for a gateway refund reference.

- Acceptance: An online gateway call that returns an immediate "success"
  response does not itself mark the refund `succeeded`; only the corresponding
  webhook does. A refund against a COD or bank-transfer payment reaches
  `manual_pending` **without** any webhook or gateway call, and can be settled
  to `succeeded` — the original requirement made this case impossible, and a
  test must prove a COD refund can now reach a terminal state. `settle()` on a
  refund that is not `manual_pending` is rejected 422; concurrent settle calls
  settle it exactly once.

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

### Allocation Across Payments

**REQ-052-006**: `RefundService` decides which `Payment` rows a refund is drawn
from; the caller names order lines and an amount, never a payment. The
algorithm runs inside one transaction:

1. **Per-line refundable balance** — `order_items.line_total −
   order_items.refunded_amount`. Lines with no balance are dropped. If the
   requested total exceeds the sum of balances, reject before any write.
2. **Lock the payment set** — select the order's `paid` / `partial_refund`
   payments `ORDER BY id` with `lockForUpdate()`.
3. **Headroom per payment** — `payments.amount − SUM(refunds.amount WHERE
   status IN (pending, manual_pending, succeeded))`.
4. **Allocate oldest-payment-first** — `min(headroom, remaining)` from each,
   creating one `refunds` header per payment leg, each dispatched by its own
   payment's gateway kind (REQ-052-002).
5. **Update caches** — `payments.refunded_amount`/`refunded_at`,
   `order_items.refunded_amount`/`refunded_qty`, `orders.refunded_total`, and
   the derived `payments.status` / `orders.payment_status`.

- Acceptance: The `lockForUpdate()` in step 2 is what makes REQ-052-001's
  concurrency guarantee real — a pre-save check alone is not sufficient and is
  explicitly not acceptable here. A test must run two concurrent refund
  requests against the same order and assert their combined amount never
  exceeds the captured total. An order paid with two payments produces two
  refund rows for a refund spanning both, not one row with an ambiguous
  source. Derived statuses are recomputed from the ledger, never assigned by
  hand.

### Per-Line Net/Tax Split

**REQ-052-007**: Each allocation is split pro-rata across its lines by
refundable balance, storing `amount` (net of tax) and `tax_amount` separately
per `refund_items` row, using each line's own effective tax ratio. **The last
line absorbs the rounding remainder** so `SUM(amount + tax_amount)` equals the
parent `refunds.amount` exactly.
- Acceptance: For any refund, `SUM(refund_items.amount + refund_items.tax_amount)
  = refunds.amount` to the cent — verified by a test using an amount that does
  not divide evenly across lines (e.g. `10.00` across three lines). Without the
  split, a refund cannot be reported to a tax authority and the planned
  `Invoice` module cannot produce a credit note — and the effective tax ratio
  at refund time cannot be reconstructed afterwards, so this is not deferrable
  (see `documentation/modules/invoice.md` § Forward-Compatible Hooks).

### Refund Preview

**REQ-052-008**: `RefundServiceInterface::preview()` returns the canonical
numbers for a proposed refund without mutating anything: per-line refundable
balance, total refundable, the payments that would be drawn on, and which of
those legs would settle manually. It is exposed at
`POST /api/tenant/v1/orders/{order}/refunds/preview` and consumed by
`053-order-return` rather than that module recomputing the math.
- Acceptance: The preview performs no writes and takes no locks it does not
  release; the numbers it returns are produced by the *same* code path
  `initiate()` uses, so a preview and the subsequent refund cannot disagree.
  `053`'s return preview composes this rather than duplicating it.

### Non-Atomic Dispatch and Reconciliation

**REQ-052-009**: Refund dispatch and the downstream cascade (cache updates,
derived statuses, notifications, any restock coordination) are deliberately
**not** wrapped in one transaction spanning the external call. Once an online
gateway accepts a refund, that money has moved and a local `DB::rollBack()`
cannot undo it. If the cascade fails after a successful dispatch, raise a
`Log::critical` reconciliation incident carrying the refund id, payment id, and
gateway reference — never silently revert local state into disagreement with
reality.
- Acceptance: A forced failure in the post-dispatch cascade leaves the refund
  row and its gateway reference intact and emits a `critical` log entry; it
  does not delete or reverse the refund. The allocation/validation work in
  REQ-052-006 *is* transactional — only the boundary around the external call
  is deliberately open. Manual-gateway refunds have no such hazard, since
  nothing has moved when the row is written.

## Compliance Gaps

> IMPLEMENT spec — no code exists yet (not even models); this section lists
> doc-vs-reality dependency gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| **Original REQ-052-002 made the MVP unbuildable**: webhook-only confirmation, against a Payment MVP whose only driver (COD) has no webhook — every refund would have been permanently `pending` | This spec vs. `specs/051-payment/spec.md` (both as originally written) | **Blocking — resolved 2026-08-03** by scoping webhook confirmation to online gateways and adding `manual_pending` + settle |
| Doc lists `Wallet`, `Commission`, `AuditLog`, `Return` (OrderReturn) as dependencies — none exist yet in this rollout | `documentation/modules/refund.md` vs. actual module inventory | Resolved via Clarifications + REQ-052-005 |
| No `RefundStatus` backed enum exists (no models exist at all yet) | Constitution Principle III | N/A — addressed as part of this from-scratch build |
| Scaffolded `refund_items` has no `tax_amount`, so a refund records no tax split — unrecoverable after the fact and blocking for credit notes | `Modules/Refund/Database/migrations/..._create_refund_items_table.php` vs. `documentation/modules/invoice.md` § Forward-Compatible Hooks | Resolved 2026-08-03 via REQ-052-007 |

## Success Criteria

- A refund can never be approved or executed for more than the remaining refundable amount on an order, including under concurrency and including while an earlier refund is still `pending` or `manual_pending`.
- An **online** refund's state is always webhook-confirmed, never inferred from a synchronous gateway call.
- A **COD or bank-transfer refund can actually be completed** — the defect this amendment exists to fix.
- A Vendor Admin's refund visibility never crosses vendor or tenant boundaries.
- Requesting a not-yet-available refund method (wallet) fails cleanly, never with a 500.
- `SUM(refund_items.amount + tax_amount)` always equals `refunds.amount` exactly, so the planned `Invoice` module can issue a correct credit note without reconstructing anything.
- What a support agent is shown in a preview is what the refund actually pays out.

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

- A gateway refund's webhook never arrives (network issue on the provider's side) — the doc's own risk note requires a scheduled reconciliation job to poll and retry, then flag for manual review after N attempts; this is noted as a near-term follow-up (see Out of Scope) rather than built in this initial pass, since it requires a new scheduled job with its own retry/backoff design. **A `manual_pending` refund is explicitly not in that job's scope** — it is waiting on a human by design and belongs in an ops work queue, not an error-recovery path.
- Two concurrent refund requests against the same order together exceed the captured amount — REQ-052-001's validation must be enforced with the same transaction+lock rigor as Inventory's/Cart's own established concurrency-safety precedents, not just a pre-save check. REQ-052-006 step 2 specifies the lock.
- A refund is requested before the underlying payment has actually settled (gateway distinguishes void vs. refund) — out of scope for this MVP; flagged as a doc-documented risk, not resolved here.
- A refund spans two payments of *different kinds* on a split-tender order (e.g. part gift card, part Paymob) — this produces two refund rows with different terminal paths, one webhook-confirmed and one `manual_pending`. The parent request is only fully resolved when both legs are.
- A refund is requested against an order settled by the `system_credit` zero-total payment (051's REQ-051-008) — there is nothing to refund; the headroom calculation yields `0.00` and the request is rejected before any dispatch, not silently accepted.
- An admin settles a `manual_pending` refund for money that was never actually sent — not preventable in software; mitigated by requiring and recording `settled_by`, so the decision is attributable.

## Assumptions

- Per Clarifications, this MVP implements only `method: gateway` refunds fully; `method: wallet` is defined in the request contract (so the API shape doesn't need to change later) but always resolves to `FeatureUnavailableException` until `Wallet` (Tier 8) exists. "Gateway" here covers both kinds — online *and* manual — since manual refunds still allocate against a `Payment`.
- No approval workflow exists in this MVP (`pending → {succeeded, failed}`, plus the `manual_pending` waypoint for manual gateways; no `approved`/`rejected` intermediate states) — the doc's own TODO ("Add refund reason taxonomy and approval workflow") is explicitly deferred. `manual_pending` is a settlement waypoint, not an approval step: it records that money is owed, not that someone needs to authorise it.
- `orders.refunded_total` and `order_items.refunded_amount`/`refunded_qty` migrations live in *this* module rather than `Modules/Order`, because Refund is what writes them and `050-order` is already implemented and merged. `Modules/Order`'s own migrations are not reopened. (`051` owns `orders.paid_at` on the same principle.)
- `refund_items.tax_amount` is required by the planned `Invoice` module (spec `076-invoice`) and cannot be backfilled later — the line's effective tax ratio at refund time is not recoverable afterwards. It ships here regardless of when Invoice does.
- The doc's Open Decision #1 (vendor response window) and #2 (who funds goodwill refunds) don't block this MVP's scope, since Vendor Admins are read-only in this pass (no response action to have a window for) and goodwill-refund funding is a settlement/accounting question belonging to `SettlementPayout` (058, Tier 8), not this module.
- A scheduled reconciliation job for stuck `pending` refunds (the doc's own risk mitigation) is flagged as a near-term follow-up, not built in this pass — see Out of Scope.

## Dependencies

- **Requires**: `Payment` (051, this same tier — supplies `PaymentGatewayInterface::refund()`), `Order` (050, this same tier).
- **Enables**: `OrderReturn` (053, next in this tier) will consume this module's `RefundServiceInterface` to trigger refunds from an approved return.

## Out of Scope

- Store-credit (`method: wallet`) refunds' actual execution — defined in the contract shape but not functional until `Wallet` exists (Tier 8).
- Commission clawback and inventory-restock coordination — lazy ports only, real implementation waits on `Commission` (Tier 8) and `OrderReturn` (053).
- A scheduled reconciliation job for stuck **online** `pending` refunds — flagged as a near-term follow-up per Assumptions, not built here. `manual_pending` refunds are never in this job's scope.
- Refund approval workflow, reason taxonomy, and vendor response windows — all explicitly deferred per the doc's own open TODOs/decisions.
- Credit notes — the planned `Invoice` module (spec `076-invoice`, Tier 8). This spec's only obligation to it is `refund_items.tax_amount` (REQ-052-007) and a stable per-refund id; see `documentation/modules/invoice.md` § Forward-Compatible Hooks.
- Restocking / cancellation fee policy — an open decision recorded in `documentation/modules/return.md`, not encoded here. This MVP refunds the full refundable line value.

## Clarifications

### Session 2026-07-10

- Q: Should `method: wallet` be accepted by request validation and fail at the service layer (stable API contract), or rejected at validation until Wallet exists? → A: Accept `method: wallet` in validation, fail at the service layer with a clear "feature unavailable" error (stable API contract, matches Cart's established lazy-port pattern)

### Session 2026-08-03 (amendment)

- Q: REQ-052-002 requires webhook confirmation for a refund to reach a terminal state, but `051`'s MVP gateway (COD) has no webhook — so no refund in the MVP can ever complete. How is this resolved? → A: Scope webhook confirmation to **online** gateways only. Manual gateways (`cod`, `bank_transfer`) commit a `manual_pending` refund that reserves headroom immediately and is closed by an explicit tenant-admin `settle()` recording `settled_by`. `051` was amended in the same session to ship both gateway kinds.
- Q: Is `manual_pending` an approval step? → A: No. It records that money is owed and reserved, not that someone must authorise it. There is still no approval workflow in this MVP.
- Q: Which module owns `orders.refunded_total` and the `order_items` refund caches, given `050-order` is implemented and merged? → A: This module — Refund is what writes them. `051` owns `orders.paid_at` on the same principle. `050`'s migrations are not reopened.
- Q: Should `refund_items.tax_amount` wait for the Invoice module that needs it? → A: No. The effective tax ratio at refund time cannot be reconstructed later, so a refund recorded without the split can never produce a correct credit note. It ships here.
