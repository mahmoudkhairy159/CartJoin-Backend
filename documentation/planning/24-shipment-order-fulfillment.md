# Shipment evidence and whole-order fulfillment

Status: implementation in progress after source audit, 18 November 2026.
The schema and [packing APIs](../modules/shipping-packing.md) now implement
quantity allocation, explicit confirmation, reopen/void decisions, scoped
permissions, replay/fingerprint protection and immutable receipts. Shipping and
ShippingProvider regression128 tests/426 assertions passes for the current
checkpoint. The additive packing migration is applied to local MySQL and preview
SQLite, preserving existing order/item/parcel counts. Tenant/vendor packing
workspaces and read-only platform oversight are implemented with EN/AR guides,
an interactive four-step tour and localized32-second screenshot clips. Trusted
carrier observations are now retained through the
[Shipping evidence port](../modules/shipping-evidence.md), atomically with their
verified producer receipts. Packing guards and fingerprints consult retained
evidence, with explicit test and timing metadata. Reasoned store physical confirmation, guarded Order integration and customer
partial-fulfillment presentation are implemented with all-role bilingual views.
The activation flag remains off while final cross-module acceptance completes.
The Shipping-owned physical-assessment policy and fresh scoped read port now
qualify sealed quantity coverage, independent provenance, coherent actual times
and separate test/live coverage. This is not an Order transition or a payment
decision. The Order-owned [receipt port](../modules/order-fulfillment.md) is now
implemented with sequential, scoped, atomic transitions and focused
tests. The [Shipping coordinator and reconciliation](../modules/shipping-fulfillment-projection.md)
now retain source work and have controlled integration tests; automatic execution
remains off pending final financial/recipient and cross-dashboard acceptance gates.
Review reminders now retain due/sent/retry records rather than cache scheduling
markers; duplicate requests cannot bypass the three-day minimum. Test fulfillment
receipts are excluded from review eligibility. Notification transport recovery,
COD/net-refund rewards and the remaining activation gates still require work.
Dispatch now commits internal credit and stock atomically with exact tender checks,
unswept Loyalty expiry protection and immutable seller allocation. A later cash
collection reuses those commitments. COD amount/currency and post-handoff payment
replacement checks are implemented; they do not imply cash collection or completion
of the remaining operational and dashboard acceptance gates.
Validation: Shipping/provider193 tests638 assertions; final physical-policy39
tests99 assertions and four scoped database tests16 assertions pass. Read-only
local MySQL16 orders and preview SQLite22 orders retain counts and lifecycle.
Product review is delivered. Existing orders and shipments must be preserved.

## Baseline audit and remaining gaps

- The initial lack of item allocation and complete packing declaration is closed
  by packing manifests. Counting parcels alone still cannot prove that every
  purchased unit dispatched or arrived.
- Manual ShipmentService emits operational ShipmentStatusChanged after commit.
  Signed carrier and accountable tenant-store evidence are retained immutably.
  The default-off coordinator advances the Order only from full qualifying
  quantity coverage and financial/stock readiness through Order receipts.
- Current manual shipment statuses remain operational claims. Legacy status
  alone does not prove authenticated carrier delivery. Generic Order Shipped
  and Delivered writes are rejected; use the evidence workflow.
- Order owns transitions and the OrderDelivered event consumed by loyalty and
  other domains. Generic updateStatus assumes an actor object. Do not pass null
  into it from a worker or create a fictitious human reviewer.
- MarketplaceOps derives actual dispatch timing from live immutable Order
  receipts and fresh later exact physical assessments. History recording time
  never substitutes for unknown actual time; test/unknown observations do not
  qualify for exact on-time/late metrics.

## Boundaries and dependency direction

Shipping owns packing manifests, parcel/item allocation, sealing and authenticated
shipment evidence. ShippingProvider verifies provider callbacks and delegates
normalized evidence through a Shipping-owned port. Shipping may call an
Order-owned fulfillment contract; Order must not depend on Shipping or
ShippingProvider. MarketplaceOps consumes Order/Shipping evidence, not vice
versa. No business logic goes in app/.

Order owns its lifecycle, history, downstream OrderDelivered dispatch and the
durable whole-order fulfillment receipt. Automated history uses a real system
source with nullable actor ID, not a forged staff identity. Confirming physical
delivery must never imply that a payment or COD remittance was collected.

## Packing business rules

1. An order belongs to one immutable seller group. Match the order, parcels and
   item snapshots by tenant/order/vendor; never use the current product's owner.
2. A packing draft assigns positive integer purchased quantities to explicit
   parcels. Preserve purchased quantities and report Refund-owned settled unit
   quantities separately; allocate the remaining physical units. Monetary refund
   amounts alone do not reduce this target. Reject foreign IDs, duplicated lines, over-allocation, empty parcels
   and quantities above the purchased snapshot. Tenant identity is resolved, and
   vendor identity comes from the authenticated approved workspace.
3. An authorized operator explicitly seals the manifest after every purchased
   quantity is allocated exactly once. Partial draft allocations are useful but
   cannot advance the whole order. A label is neither a seal nor dispatch proof.
4. A seal records its actor, version, fingerprint and immutable allocation
   snapshot. Commands need UUID retries and expected revision. Replaying an
   identical command returns the original receipt; changed payload/revision is
   a conflict. Readiness must be recomputed under locks.
5. Before any handoff evidence, an explicit reasoned revision can reopen a plan
   while retaining its old seal receipt. After handoff, do not silently move
   quantities or add a parcel to the sealed set. Replacement/reshipment belongs
   to a deliberate correction/return workflow.
6. Incorrect unused parcels need a reasoned void action, not deletion of
   tracking history. Only pre-handoff parcels with no retained active carrier
   booking may be voided. Existing label deletion is not proof that a live
   carrier booking was cancelled. Test/manual cancellation must stay marked.
7. New parcels cannot be appended behind a sealed manifest. Check this in every
   create path, including vendor APIs and trusted services, under the same order
   lock used for manifest commands.
8. Legacy unallocated shipments remain visible and need deliberate allocation
   and sealing. Do not invent allocation or historical confirmation in a seeder,
   migration or background repair.

## Evidence and order transitions

- Maintain source/provenance separately from status: authenticated carrier
  evidence, authorized store manual confirmation, vendor operational claim, and
  unknown historical evidence are different facts. Preserve test-mode marking.
- A vendor's manual delivered claim is not independent delivery proof for an
  automatic whole-order delivered transition. Provide the store a reasoned
  confirmation path; carrier callbacks must pass signature, tenant credentials,
  shipment/provider binding, replay and timestamp checks first.
- Dispatch requires the sealed purchased quantities to be covered by qualifying
  evidence for every included parcel. Delivery requires all those quantities to
  have qualifying delivery evidence. Zero parcels/items never means complete.
- Processing precedes shipped; shipped precedes delivered. Do not confirm an
  unpaid pending order merely because a callback arrived. Packing acceptance
  can explicitly start processing for an eligible confirmed order.
- Cancelled/refunded orders are never resurrected. A returned parcel does not
  refund an order or release money. Later return tracking must not reverse an
  already recorded delivered order automatically.
- A first observed Delivered/InTransit callback can prove a physical outcome
  without establishing the actual earlier handoff time. Keep unknown dispatch
  timing distinct from an exact Dispatched receipt. Reject future timestamps;
  retain authenticated out-of-order observations without regressing state.
- Recheck locked current evidence when processing an event. Do not trust an old
  queued Eloquent object. Serialize manifest changes, parcel creation, callbacks,
  cancellation and order transitions consistently. Make order status/history and
  fulfillment receipts atomic; downstream effects dispatch after commit.
- A bounded, tenant-safe queued reconciliation repairs missed projections.
  Reprocessing must not duplicate history, loyalty, settlement or notifications.

## Interfaces and user experience to deliver

- Tenant: create seller-consistent parcels for tenant-owned or vendor orders;
  see unallocated units, save packing drafts, review/seal/reopen before handoff,
  void unused parcels safely, and explicitly confirm supported manual evidence.
- Vendor: same packing workflow for its approved store and immutable seller
  group; no access to sibling orders or staff identity/evidence secrets.
- Admin: read-only whole-order allocation, provenance and receipt oversight with
  explicit owning store/vendor. Any supported override must be a separate
  authorized, reasoned command, not generic status editing.
- Customer: tenant-isolated order and parcel progress, partial dispatch/delivery
  explanation and test-provider markers. No operator-only notes or private files.
- Replace unsafe direct shipped/delivered transitions where necessary with the
  explicit packing/evidence workflow and actionable errors. Preserve legitimate
  manual fulfillment through deliberate confirmation, not a bypass or silent flag.
- EN/AR guides and actual local browser captures accompany the completed flow.

## Verification and release gates

Test unauthenticated/unauthorized requests, wrong tenant/vendor/order-item IDs,
store-owned orders, immutable seller snapshots, multi-parcel partial quantities,
over-allocation, stale seal, replay, void/reopen guards and concurrent new parcel
creation. Include deleted/currently reassigned product references and legacy
unallocated records. Exercise signed callbacks, manual/vendor provenance,
out-of-order/repeated events, missing dispatch times and reconciliation.

Verify pending/cancelled/refunded orders do not advance. Prove delivery once for
all quantities with one status history/event and no duplicate loyalty or
settlement effects. COD remains unpaid until Payment records collection; failed
payments, refunds and inventory reservations must retain their own invariants.
Test MySQL query/lock compatibility and migration down without resetting working
data. Test all four dashboards and their related order/return/financial views.

Only claim this boundary complete after backend, UI, browser, bilingual media and
master publication evidence exists. Live carrier credentials, real bookings,
commercial pilot sign-off and deployment remain separate external gates.


## Partial-obligation closure checkpoint

Retained partial parcel handoff now protects cancellation, failed-collection
release, payment replacement and attached stock/credit expiry before the whole
order reaches Shipped. The Order-owned `PhysicalHandoffReadInterface` recognizes
immutable parcel and whole-order receipt proof, including test proof, under
resolved scope. Labels, packing and editable statuses alone are not proof.
Mutation consumers retain store → sorted Order → reservation/account locks and
recheck ownership. Inventory marks blocked release for attention without freeing
units. Payment online-provider requests stay outside DB publication locks; a
handoff arriving during the request blocks local payment/redirect publication
and retains the provider-owned intent reference for reconciliation.

The user Invoice/staff Order `can_cancel` capability agrees with the authoritative
mutation boundary. Per-role progress is allowlisted, English/Arabic, test-marked,
quantity-based and tolerant of unknown physical times. Customer reads exclude
staff reasons/private evidence IDs and verify purchase ownership under the same
store/order transaction. Reconciliation retry has its own immutable reviewer /
reason / pre-retry snapshot receipt; it never rewrites the sealed revision.

Default `SHIPPING_AUTO_FULFILLMENT_ENABLED=false` remains deliberate. Named local
preview `TEST-PHYSICAL-PROGRESS-20261118` demonstrates three units in two parcels,
with one test-only received unit and no real carrier action, collection or Order
lifecycle advancement. Existing working purchases are not changed for screenshots.
