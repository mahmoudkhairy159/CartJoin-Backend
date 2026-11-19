# Whole-order fulfillment coordination

Automatic projection requires both `SHIPPING_AUTO_FULFILLMENT_ENABLED=true` and
inclusion of the store ID in the comma-separated
`SHIPPING_AUTO_FULFILLMENT_TENANT_IDS` setting. Both default to disabled.
Evidence capture remains active independently of execution.
Reasoned store confirmation, partial quantity dashboards and explicit retry
are implemented. Do not enable execution until final payment/credit servicing,
durable notification recipients and cross-module acceptance are complete.

## Durable input and tenant identity

Every new verified carrier observation and recorded packing command writes a
`shipment_fulfillment_projection_requests` row in the same transaction. An
existing row increments its requested generation. Producer failure rolls both
the evidence and request back. Identical source replays do not invent another
request generation.

For a signature-verified callback without an existing tenant context, Shipping
temporarily establishes context from the already verified and freshly locked
parcel's tenant. Context is restored afterward; body/header identity alone does
not authorize a switch. A conflicting active tenant remains blocked by the
scoped parcel lookup. Background jobs use the canonical tenant-aware middleware.

With automatic execution enabled, a critical worker is enqueued after commit.
The persisted request survives a missed enqueue. Maintenance reconciliation
scans due work by ID in tenant-scoped batches and can seed missing requests from
existing current sealed plans. It does not create packing, carrier observations
or historical delivery facts. Draft and terminal orders are not seeded as
completed physical work.

## Rechecking and applying stages

The coordinator locks store/order/request, then reads the current manifest,
parcels/items/allocations and retained evidence under the same outer transaction.
The physical evaluator must accept exact sealed coverage and source/timing rules.
The coordinator calls the Order-owned receipt port sequentially for Processing,
Shipped and Delivered only as the evidence permits. A seal needs its actual
confirmation timestamp; null is never replaced with the current time.

Editable parcel statuses remain operational updates. Only the qualified live
evidence path can commit stock and tenders. An initial qualified parcel handoff
protects custody and triggers the same financial checks before whole-order
coverage is complete. Evidence remains retained during a financial retry.
Test observations cannot create Order receipts or financial commitments.

Order independently checks scope, seller, quantities, financial release and
inventory. Only Order writes its lifecycle/history/receipt and durable event
publication. A stock or receipt failure rolls the current attempted projection
back, including partially applied stages in that unit of work. Previously
committed receipts remain unchanged. Completed phase receipts prevent duplicate
history and delivery events.

## Recovery and attention

Request state is a one-based tiny integer: Pending, Blocked, Complete, Retry or
Attention. Requested/processed generations are counters, not status codes.
Waiting for physical evidence or financial readiness is Blocked and rechecked
after five minutes, including when no new carrier callback arrives. Terminal
orders do not resurrect or acquire invented system decisions.

Failures retain only an exception class, attempts and bounded exponential delay;
five failed attempts require attention. A new genuine input generation resets
the failure budget. Different generations never rewrite immutable source facts.
The dashboard retry/attention workflow is still required integration work.

## Current verification scope

Controlled tests exercise complete stage progression exactly once, a payment
hold repaired without another callback, atomic stock-failure rollback and bounded
retry/attention. Signed producer tests cover atomic durable-request failure,
replay generation and context restoration. These do not yet claim real provider,
mixed-tender COD, customer-dashboard or commercial-pilot acceptance.


## Historical dispatch reader for operational reports (in development)

`HistoricalDispatchReadInterface::forOrders(tenantId, orderIds, knowledgeAsOf)`
accepts at most 200 distinct positive Order-owned IDs. A conflicting resolved
store returns 404; a central report worker may call with explicit tenant scope.
The reader returns only operational evidence fields, never tracking identifiers,
actor identity, private explanations or item/customer details. It changes no
fulfillment, policy, financial or report state.

Order supplies its immutable forward placement/lifecycle and physical receipt
port. The result distinguishes recorded whole dispatch, known incomplete recorded
whole dispatch and unknown source state. A whole SHIPPED receipt with no physical
occurrence stays a whole-dispatch fact with an unknown clock. Delivery, label
creation, a single parcel and current mutable status cannot supply that clock.
Known receipt occurrence remains the original authoritative fact; later conflicting
observations make coverage uncertain rather than overwriting it.

For an unknown receipt clock, Shipping resolves exactly one immutable SEALED event
matching original manifest ID/revision, tenant, order, seller and canonical frozen
item quantities. Its snapshot binds the original parcel/allocation set. Today's
manifest, refunded quantities, allocations and parcel statuses are never read.
The existing physical evaluator rechecks original exact coverage, trusted producer
attribution, chronology and test/live selection using retained evidence observed
strictly before the exclusive knowledge cutoff. Every physical observation must
also be no later than its own recording time. Each original required parcel needs
an explicit DISPATCHED instant, no earlier than placement and no later than the
original whole-order decision. Later-retained backdated proof may refine a later
snapshot; later delivery is allowed but cannot manufacture dispatch time.

Packing events' `occurred_at` is stamped by the server producer with `now()` and
serves as the retained command recording boundary. Carrier/store evidence has a
separate immutable `recorded_at` boundary. Second-precision SQL timestamps at an
exact UTC cutoff are excluded, including on SQLite. Reads are bounded to 200
packing events and 2,000 evidence observations per order; overflow is incomplete
coverage, never a silently truncated complete result.

`handoff_state` is `present`, `none` or `unknown`. Missing receipts alone do not
establish absence. `none` requires an explicit retained cancellation check from
the locked producer that actually checked for physical obligations, with no
contradicting known evidence. Unsupported source attribution or contradictory
parcel chronology keeps coverage uncertain. An exact `first_handoff_at` requires
original bound parcel coverage and explicit dispatch time for every required
parcel; it is not the whole-order maximum or the earliest available partial clock.

Focused pure-policy and database tests cover frozen-seal reconstruction after
reopening/refund changes, missing/ambiguous seals, wrong ownership, delivery-only
and mixed test/live evidence, late backdated observations and exclusive cutoffs,
post-decision dispatch assertions, invalid attribution/chronology, partial handoff,
verified cancellation absence, scope, bounded reads and read-only behavior. This
source implementation is not a live provider or full report release claim.
