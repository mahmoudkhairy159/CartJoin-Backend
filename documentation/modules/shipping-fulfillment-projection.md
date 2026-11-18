# Whole-order fulfillment coordination

Development implementation behind `shipping.auto_fulfillment_enabled`, default
false. Source work capture and internal coordinator tests are implemented.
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
