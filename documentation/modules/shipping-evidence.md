# Retained shipment evidence

This Shipping-owned boundary records provenance independently from editable
parcel status. Whole-order dispatch/delivery projection and explicit store manual
confirmation remain implementation work under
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
confirmation2, vendor claim3, unknown legacy4. Only the authenticated-carrier
writer is connected here; other labels do not claim those workflows have shipped.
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

## Locks and verification

Carrier ingestion, evidence writes, parcel updates and label creation/deletion
serialize store → order → parcel, re-reading current scoped rows. Packing retains
store → order → manifest → parcel. This closes the parcel-first lock inversion.

Tests cover signed replay, spoofing, signature/ownership, source isolation,
immutability, FK ownership, migration reversal, atomic failure, UTC normalization,
late/contradictory/future times and packing conflict/reopen/void guards. No real
carrier call or deployment is required.
