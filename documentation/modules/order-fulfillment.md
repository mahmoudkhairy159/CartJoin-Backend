# Order-owned physical fulfillment receipts

Development implementation in progress. The internal receipt/transition port,
durable event publication and Shipping coordinator have focused integration
tests. Source records now retain durable work requests, but automatic execution
is disabled by default while financial release, recipient idempotency, explicit
store confirmation and buyer/staff progress are completed. This is not a complete
fulfillment release.

## Boundary and transaction

`OrderFulfillmentInterface::apply(PhysicalFulfillmentData)` consumes trusted
internal evidence, never an HTTP request body. The producer must retain its
store/order/evidence locks in the same outer transaction. A matching resolved
tenant context is required; wrong tenant/order/seller identity returns not found.
Order imports no Shipping classes or tables. Manifest identifiers are opaque.

The port rechecks purchased/refunded/remaining quantities and frozen seller:

| Proof stage | Required current status | Result |
|---|---|---|
| Complete sealed packing | Confirmed | Processing |
| Qualified whole-order handoff | Processing | Shipped |
| Qualified whole-order delivery | Shipped | Delivered |

Pending, cancelled, refunded, refund-requested, failed-payment and settlement-review
orders cannot advance. Existing manual stages are not relabelled as new system
decisions. Dispatch/delivery invoke Order's existing inventory preparation;
failure rolls receipt, history and transition back atomically.

## Financial boundary

Payment implements Order's `FulfillmentPaymentPolicyInterface`. Paid or partially
refunded orders need completed settlement and no review hold. Unpaid release
requires the latest scoped COD attempt in an eligible pending state and matching
currency. Bank-transfer proof awaiting approval is not COD. Checkout payments
belong to the parent invoice; legacy payments belong to their order. Contradictory
mixed associations do not qualify.

The port never collects cash, captures an external payment or rewrites monetary
snapshots. Dispatch preparation now commits Wallet/GiftCard/Loyalty authorizations
atomically with stock preparation, using the same deterministic capture keys as
later paid settlement. A failure rolls back every credit mutation and the
`internal_tenders_committed_at` acknowledgement. Repeated handoff/delivery and
later COD collection reuse the committed tenders instead of spending again.

Wallet capture must equal the purchased Wallet amount, GiftCard consumption must
cover its purchased amount, and new checkout orders retain a separate
`loyalty_discount_total` to check the consumed Loyalty value. An unswept expired
Loyalty reservation is not spendable. Historical combined discounts retain a
null Loyalty split; the migration does not guess one. Allocation uses immutable
order-item seller snapshots, including null store ownership, rather than current
product ownership. Reward resumption after later collection and net-refund earning
remain separate activation work.

Unpaid COD release also checks the exact positive external remainder and currency.
For an invoice payment this includes all active seller groups, excluding cancelled
orders. A mismatched amount needs reconciliation. New payment attempts are refused
when a child order retains handoff history, a fulfillment receipt, a committed
internal tender or a current dispatched state, even after an editable status reset.
English/Arabic payment errors explain that the existing collection needs review.
Payment writers and Order mutations acquire the same store lock before their
owned records; controlled two-connection InnoDB tests verify this boundary.

## Retained facts and timing

`order_fulfillment_receipts` has a tenant/order/stage unique key, immutable model
hooks, proof/quantity hashes, canonical quantity snapshot, test flag, nullable
actual occurrence and separate recorded time. Internal hashes and quantity
snapshots are hidden from implicit serialization. A repeated stage returns its
first receipt without rewriting it or repeating history/events, even if a later
observation changes the current producer proof hash.

History references the receipt through a composite tenant/order ownership key.
System decisions have null human actor fields. `occurred_at` stays null for
unknown dispatch timing; `created_at` records when the row was written. Existing
history receives no invented receipt or physical time. Future/pre-placement
physical times are rejected. Later timing corrections require additional retained
evidence, not mutation. Marketplace metrics must distinguish unknown physical
timing from recording time before automated projection is enabled.

Each transition creates a pending event publication in the same transaction as
its receipt and history. A tenant-aware critical job publishes
OrderStatusChanged/OrderDelivered after commit with optional test and
physical-time metadata. The durable record survives failed queue enqueue or a
listener exception; a per-tenant maintenance sweep recovers pending work. Status
and delivery are tracked separately so a delivery retry does not republish an
already acknowledged status event. Claims have five-minute lease tokens and
bounded exponential retries; five failed claims require attention. Expired
worker leases can be reclaimed, while stale tokens cannot acknowledge work.
Subscribers must tolerate at-least-once delivery within an individual event.
Review reminders now use durable due/sent/skipped/retry records. Duplicate events
cannot bypass their three-day minimum; see [Review](review.md). Generic transport
recovery and operator attention screens remain work.

The fulfillment port excludes test proof from order transitions, event
publication and financial preparation. Historical test deliveries remain
readable and ineligible for loyalty rewards and review reminders. Unpaid
delivery is also ineligible for loyalty rewards. Outbound order events carry
an explicit test flag and nullable physical time. Legacy queued events lacking
the new optional fields remain readable.

## Migration and verification

Each new receipt also freezes its allowlisted event payload and recording time.
A delayed publisher may load the current Order for recipient eligibility, but
webhook data describes the original decision, not a later cancellation/refund.
Snapshot tenant/order ownership is checked, private fields are excluded, and the
snapshot is hidden from implicit receipt serialization. The additive
`235000` migration leaves historical snapshots null rather than inventing them.

The additive `2026_11_18_210000` migration creates receipts and optional history
fields. Composite keys reject cross-order/cross-tenant links; one stage cannot
have duplicate receipts. The tested down path preserves orders/items/legacy
history. The producer ownership index is retained for possible other consumers.

Applied only to local MySQL and the named isolated SQLite preview, preserving
orders/items/shipments/history/payments/invoices and lifecycle fields. No receipt
was invented for historical orders. Focused receipt/schema/side-effect checks and
related regression results are tracked in the development progress log. No live
deployment or provider activation is included.

## Exclusive physical transition boundary

Generic staff `OrderService::updateStatus` rejects SHIPPED and DELIVERED even
with a valid payment and a permitted generic status action. Use reasoned tenant
store parcel confirmation or signed carrier evidence instead, then the retained
whole-order coordinator invokes this receipt port. Other ordinary status actions
retain their existing rules. `prepareForDispatch` remains the financial/stock
boundary used here; its internal-credit commitments and unpaid COD semantics are
unchanged. Staff generic dropdowns omit physical stages rather than offer an
action that cannot satisfy their evidence requirements.


## Partial handoff protects obligations before full status

`PhysicalHandoffReadInterface` is Order-owned and implemented/bound by Shipping.
`hasForOrder(tenantId,orderId)` is a scoped, context-matched read of immutable
parcel handoff or immutable Order Shipped/Delivered receipts. Obligation checks
include test evidence so existing reservations remain protected until review.
Live fulfillment checks use `includeTest: false`. Mutation callers retain their
canonical store/order locks. `hasForInvoice` locks the store and sorted seller
orders in a nested transaction, and an outer local publication transaction
retains those locks. Editable statuses, labels and packing alone do not count
as retained proof.

Order cancellation and failed-payment release use this read even while the
whole-order state remains Confirmed. Failed collection marks payment failed for
review without cancelling/releasing already dispatched obligations. Scope-aware
`can_cancel` is allowlisted on staff Order and buyer Invoice nested-order reads;
UI capabilities supplement, never replace, the authoritative locked mutation guard.
Inventory/credit consumers use the same port before their own reservation/account
locks. Physical activity does not manufacture successful payment collection.
