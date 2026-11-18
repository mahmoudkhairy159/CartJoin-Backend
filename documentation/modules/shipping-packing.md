# Packing manifests and parcel quantities

Development implementation: operator APIs and focused tests are implemented.
This document describes the Shipping-owned packing contract. Whole-order carrier/store evidence and Order receipt coordination are implemented
behind a default-off activation flag under [the fulfillment plan](../planning/24-shipment-order-fulfillment.md).

## Dashboard workflow

All staff dashboards expose `/fulfillment/orders/:id`, linked from order and
shipment detail. The page requires shipment-read authority independently of
order-read permission. Its store/seller identity and frozen item quantities stay
visible. Tenant/vendor operators can create an empty unbooked parcel with the
separate creation capability, assign quantities, explain and save drafts, confirm
complete packing, reopen before handoff and void unused parcels. Admin has reads
only, including older receipt pagination.

Local draft rows and explanations survive command errors. An unchanged retry
retains its UUID/body. Conflict409 disables further writes until an explicit
refresh; replacing unsaved rows requires confirmation and retains the explanation.
Navigation and tab close warn about unsaved work. An uncertain parcel-creation
response blocks another creation until refresh and inspection, rather than
automatically retrying a non-idempotent creation. Server capabilities and all
command guards remain authoritative. Dates follow the selected EN/AR language.

Packing reads retain localized `readiness_errors` and `order_blocked_reason`
for existing clients. They additionally return `readiness_error_codes`
(`incomplete` when allocation is not complete) and nullable `order_blocked_code`
(`order_state` when the order is ineligible). Staff dashboards translate these
stable codes in the current language without refreshing or replacing unsaved
quantities. Unknown codes fall back to the server explanation. These presentation
fields do not participate in the packing fingerprint or authorize any command.

## Actors and scope

Tenant operators manage their store's orders, including store-owned orders with a
null seller. Vendors manage only their immutable seller group in an approved
active store workspace. Platform admins have read-only packing oversight. The
order's frozen seller and purchased item snapshots are authoritative even when a
current product is removed or reassigned. No buyer notes, addresses, credentials,
private files, staff actor IDs or request hashes are returned by packing reads.
History displays team types and the deliberately shared packing explanation.

Reads require `shipments.show` (`vendor.shipments.show` for vendors). Commands
also require `shipments.fulfillment` or `vendor.shipments.fulfillment`. Parcel
creation uses the separate `shipments.create`/`vendor.shipments.create` permission.
These checks run in the service against current actor/role and workspace records
as well as at the HTTP edge. Resource scope mismatches return404.

## Operator API

Prefix: `/api/{admin|tenant|vendor}/v1/shipping/orders/{order}/packing`.

The current state includes `can_create_parcel`, independently checked against
the current actor's parcel-creation permission, an open packing manifest and an
eligible confirmed/processing order. This does not imply packing-write authority.
Platform oversight never offers creation. The shipment creation command itself
rechecks these conditions under locks; UI capabilities are advisory.

| Method | Suffix | Surfaces | Outcome |
|---|---|---|---|
| GET | `/` | All three | Current snapshot, revision, fingerprint, readiness, capabilities and last100 receipts |
| GET | `/events?before_id=...` | All three | Up to100 older receipts, newest first, with cursor |
| POST | `/save` | Tenant/vendor | Replace a packing draft's quantity allocation; an empty array deliberately clears it |
| POST | `/seal` | Tenant/vendor | Explicitly confirm complete packing and retain its snapshot |
| POST | `/reopen` | Tenant/vendor | Reopen before any handoff, preserving the prior seal receipt |
| POST | `/void-parcel` | Tenant/vendor | Void an unused unbooked parcel with an explanation, without deleting it |

Every command requires `idempotency_key` (UUID), `expected_revision` (positive
integer), `content_fingerprint` (64 lowercase hex characters) and `message`
(trimmed10–4000 characters). Save also requires `allocations`, an array of
`{shipment_id, order_item_id, quantity}`. Void also requires `shipment_id`.
Unrecognized top-level or nested allocation fields are rejected. Store, seller
and actor identity come from authenticated context, never the body. Bodies have
a technical bound of2000 allocation rows; this is not a commercial plan quota.

An identical retry returns its existing receipt with `replayed:true` and the
current state. Changed-payload replay or stale revision/fingerprint returns409.
A new parcel, changed tracking reference, order status or settled refunded unit
count changes the fingerprint and requires fresh inspection. A GET does not
create a manifest or invent a historical packing decision.

## Quantity and lifecycle rules

Each row identifies one purchased item in one parcel; quantity is a positive
integer. Duplicate parcel/item rows, foreign references, voided parcels and
over-allocation are rejected. A partial draft is valid but cannot be confirmed.
Every non-voided parcel must hold an allocation when complete packing is sealed.
Unused extra parcels must be resolved rather than silently omitted.

The response preserves original `quantity`, separately reports settled
`refunded_quantity`, and derives `required_quantity`. Only Refund's settled unit
cache reduces the physical target; monetary refunds alone do not imply that a
unit need not be shipped. A quantity refund after inspection invalidates the
fingerprint. Before handoff, reopen and correct an affected confirmed manifest;
later changes need deliberate fulfillment/return correction. Zero remaining
physical units do not become an empty successful shipment.

Pending, cancelled, refunded and delivered orders cannot be advanced by packing.
An inventory settlement review or failed/refunded payment blocks new packing.
Unpaid confirmed orders retain their payment status. Legacy already-shipped
orders may be adopted deliberately by the store operator; vendor handoff claims
cannot create a new trusted manifest. A seal does not establish dispatch,
delivery, payment collection, loyalty eligibility or settlement availability.

Both tenant and vendor parcel creation retain the same store/order locks and
refuse additions behind a confirmed manifest. Tenant creation is now
`POST /api/tenant/v1/shipments`; the seller comes from the order snapshot. A
foreign shipping method is not found. Voided parcels reject manual status,
tracking and event writes. Label purchase cannot lock a voided parcel and its
provider chooser is empty. Existing rows and receipts remain for investigation.

ShippingProvider supplies `CarrierBookingEvidenceInterface`; an unavailable
registry or retained label blocks voiding. Removing a private file does not
constitute cancellation of a live carrier booking. No live carrier integration
or booking cancellation is claimed by this development boundary.

## Data and concurrency

`shipment_fulfillment_manifests` holds current draft/confirmation state and
positive revision; `shipment_item_allocations` joins purchased item quantities to
parcels. Composite foreign keys enforce tenant and order ownership for manifest,
parcel and item. `shipment_fulfillment_events` stores immutable command snapshots,
actor attribution, explanations and request/revision uniqueness. Reopening never
rewrites the old receipt. Parcel voiding is nullable metadata, not a fabricated
new physical shipment status.

Commands lock store → order → manifest → sorted parcels/items, then recheck
current state. Parcel creation follows the same order; manual parcel changes and
label writes lock fresh parcel state so they cannot revive a voided parcel.
Retained carrier evidence independently guards handoff. Parcel snapshots include
`has_handoff_evidence`, `has_test_evidence` and `last_evidence_id`, with the latest
ID participating in fingerprint conflicts. Resetting ordinary status cannot
erase retained handoff proof. See [shipment evidence](shipping-evidence.md).
History mutations and allocation updates commit atomically. The additive
migration has a tested down path retaining orders, items and parcels; it is not
permission to reset working databases.

## Physical progress and operational recovery

Packing state now includes allowlisted `physical_progress`: required, dispatched
and delivered quantities; per-parcel units/outcome; whole-order coverage; test
provenance; actual nullable UTC times; stable assessment blockers; projection
state/attempts/next availability/pending generation and activation status. It
omits source hashes, producer payloads and customer/private files. Staff pages
explain partial coverage and actionable blockers in English/Arabic. Numeric
fractions stay LTR inside Arabic text. A paused coordinator shows no active retry
countdown. Admin stays read-only; vendors cannot attest independent store delivery.

`POST /api/tenant/v1/shipping/orders/{order}/packing/retry-fulfillment` requires
`shipments.show` plus separate `shipments.retry-fulfillment`. Use the same UUID,
revision, fingerprint and reason protocol, without parcel/outcome/time fields.
A current seal and eligible order are required. The immutable separate retry
receipt retains its reviewer, reason and pre-retry projection snapshot before
resetting pending work; it does not change a sealed packing revision or invent
physical proof. Identical retry does not enqueue another generation. Tenant and
platform reads receive the latest20 retry receipts; vendor/customer views omit
reviewer reasons. The default-off activation gate still applies.

Buyer `GET /api/user/v1/shipments/orders/{order}/progress` verifies the current
storefront purchase owner under store/order locks, independent of the customer's
first-registration tenant. Its allowlist contains counts, per-parcel outcomes,
test marker and actual nullable times only. It excludes staff reasons, evidence
IDs, blockers and private documents; wrong customer/store is404. The invoice
page shows one progress panel per seller order and offers retry for failed reads.
