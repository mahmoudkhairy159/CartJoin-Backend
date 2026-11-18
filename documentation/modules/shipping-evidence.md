# Retained shipment evidence

This Shipping-owned boundary records provenance independently from editable
parcel status. Whole-order dispatch/delivery projection is implemented behind the default-off
activation flag, with explicit store manual confirmation under
[the fulfillment plan](../planning/24-shipment-order-fulfillment.md).

## Verified carrier producer

`ShippingWebhookService` verifies the carrier signature, tenant credential
binding, provider-owned label, current parcel ownership, timestamp and event
replay key. Only then does it construct `VerifiedCarrierObservation` for
`CarrierObservationInterface`. The body cannot choose a staff actor or turn
test-provider evidence into live evidence. The test adapter remains restricted
to local/testing environments with its explicit flag.

The producer receipt, compatibility tracking event/status update and Shipping
evidence are one transaction. Evidence failure rolls all three back. Repeated
producer events do not create another observation. Shipping independently
verifies tenant/order/parcel/frozen-seller ownership and protects its own source
key against changed-content replay.

The port is internal, not a manual-confirmation endpoint. Staff status changes
and historical rows are not retroactively labelled authenticated carrier proof.
Earlier webhook receipts are not silently backfilled into this new ledger.

## Schema and sources

`shipment_fulfillment_evidence` retains tenant/order/parcel, source, opaque
producer reference/key, content hash, shipment status, test marker, nullable actor
identity, occurrence time and separate recording time. Composite foreign keys
enforce parcel and order scopes; source uniqueness guards retries. Eloquent
updates/deletes are rejected. Reversing the additive migration retains existing
order, item, parcel and provider receipt data.

`ShipmentEvidenceSource` is an integer enum: authenticated carrier1, store
confirmation2, vendor claim3, unknown legacy4. Authenticated-carrier and reasoned tenant-store confirmation writers are connected.
Vendor claims and unknown legacy statuses do not become trusted physical proof.
Booleans remain tiny integers in storage.

## Time and physical meaning

Test callbacks must supply an absolute timestamp. Missing, relative, calendar-only,
invalid-calendar and future times are rejected. SQL times without offsets mean
UTC; explicit offsets normalize to UTC. A Delivered/InTransit report does not
manufacture an earlier handoff time.

A late exact Dispatched observation is retained even after delivery. It can fill
an absent compatibility handoff time when not later than known delivery, without
regressing status. Contradictory observations remain available for reconciliation
without stamping an impossible handoff/delivery sequence into compatibility dates.
Aggregate projection must inspect evidence rather than assume every authenticated
report is physically coherent.

Packing snapshots include the latest evidence ID and handoff/test flags per
parcel. New observations invalidate an inspected fingerprint. Retained handoff
prevents reopening or voiding even if ordinary status says Pending. Credentials,
producer payload hashes and private labels are not exposed by the packing read.
Packing and retained observations alone do not advance orders or imply payment.

## Whole-order physical assessment

`FulfillmentAssessmentServiceInterface::forOrder(tenantId, orderId)` is an
internal, read-only port. It requires the already resolved matching tenant
context and returns 404 for a different tenant or order. Its repository locks
store → order → manifest → sorted parcels/items/allocations and reads immutable
observations in the same transaction. It does not create a manifest, change an
order, confirm stock, emit delivery, collect COD or award points.

The bound pure `FulfillmentEvidenceEvaluatorInterface` requires the current
sealed revision and exact remaining physical quantities. It compares current
item ownership, purchased/refunded/remaining units, active parcel identities and
allocations against the retained seal; status/tracking evolution alone does not
invalidate that allocation. Empty parcels, duplicate allocations, foreign owners,
zero remaining units and quantities changed after sealing cannot prove completion.
JSON object-key order does not affect identity comparison or the proof hash.

Only authenticated carrier observations and explicitly attributed, reasoned store
confirmations qualify. Vendor operational claims, legacy statuses and editable
parcel status do not. Store confirmation requires a positive store actor, a
10–4,000 character reason and a supported Dispatch/Deliver action. The separate permission-controlled confirmation command is described below; this
assessment read remains side-effect free.
Carrier attribution cannot masquerade as a human reviewer. Physical timestamps
must be absolute, valid, no earlier than order placement, and no later than the
assessment time. Contradictory physical chronology blocks automatic completion.

Each active parcel must cover positive allocated units. Whole-order dispatch
requires qualifying handoff for every parcel; delivery requires a retained
Delivered observation for all of them. Delivered-first/InTransit/Returned evidence
can establish handoff without supplying its exact time. Whole-order dispatch time
is known only when every included parcel has a coherent explicit Dispatched
observation; the last parcel's time is used. Whole-order delivery time is the last
parcel's delivery. A later return does not erase a prior recorded delivery or
perform any financial reversal.

Test observations remain marked. Once any qualifying live physical evidence
exists, only live observations contribute: test deliveries cannot fill gaps in
live quantities. A fully test-only assessment can describe a preview outcome,
but remains explicitly test mode. Neither mode proves payment.

The assessment includes per-parcel physical progress, used evidence IDs, machine
blockers and a deterministic internal proof hash. It is not a customer resource;
do not expose the internal evidence IDs or copy operator notes into buyer views.
Any future transition coordinator must retain the same outer unit of work while
rechecking Order eligibility and recording Order-owned receipts. Treating this
read result as a permanent authorization after its locks are released is invalid.
Queued reconciliation, Order transitions and customer presentation remain required.

## Locks and verification

Carrier ingestion, evidence writes, parcel updates and label creation/deletion
serialize store → order → parcel, re-reading current scoped rows. Packing retains
store → order → manifest → parcel. This closes the parcel-first lock inversion.

Tests cover signed replay, spoofing, signature/ownership, source isolation,
immutability, FK ownership, migration reversal, atomic failure, UTC normalization,
late/contradictory/future times and packing conflict/reopen/void guards. No real
carrier call or deployment is required.

Physical-assessment checkpoint: Shipping/ShippingProvider regression passed 193
tests/638 assertions. Final qualification tests passed 39 tests/99 assertions;
fresh scoped assessment integration passed four tests/16 assertions. Read-only
probes assessed all 16 local MySQL orders and all 22 isolated preview SQLite
orders without changing producer counts or order lifecycle fields. One preview
order had complete packing; no order was automatically advanced by the probe.

## Explicit store physical confirmation

`POST /api/tenant/v1/shipping/orders/{order}/packing/confirm-physical` requires
`shipments.show` and separate `shipments.confirm-physical` permission. It is not
registered on vendor or platform surfaces. Current active tenant staff and the
role are reloaded under store → order → manifest → sorted parcels/items locks.
The body cannot select tenant, vendor, actor or evidence source.

The command contains UUID `idempotency_key`, `expected_revision`, current
`content_fingerprint`, positive `shipment_id`, `physical_status` (4 dispatched or
6 delivered), an actual absolute `occurred_at` (`YYYY-MM-DDTHH:mm:ss+HH:mm`),
explicit Boolean `is_test` and a trimmed 10–4,000 character `message` explaining
verification. The parcel must be active, owned by the frozen seller and covered
by the current sealed allocation. Pending/terminal/review-held orders are blocked.
Times before placement, future times and contradictory retained chronology fail.

The retained immutable row records the real tenant actor, reason, manifest/revision
source reference and recording time separately from physical time. An identical
retry returns its original confirmation ID without another generation; a changed
retry conflicts409. Stale revision/fingerprint conflicts409. Wrong tenant/order/
parcel is404. ShippingProvider's scoped booking provenance port prevents a
retained test-label parcel becoming a live store confirmation, including before
its first carrier callback. Existing test evidence likewise cannot be cleared by
supplying `is_test=false`. Absence of that registry fails closed.

Each accepted fact and reconciliation request commit atomically. The fresh
assessment is rerun before commit; invalid whole-order proof rolls the new fact
back. Delivery-first evidence does not invent dispatch time. Generic Order
SHIPPED/DELIVERED writes are rejected; only the Order receipt port performs those
stages after full physical and financial readiness. Recording a parcel fact alone
never collects COD, approves payment or awards rewards. Local execution remains
default-off until the cross-module acceptance gate.
