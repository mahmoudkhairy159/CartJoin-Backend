# Checkout payments and recovery

One checkout creates one initial payment operation per tenant and invoice.
Explicit payment retries remain separate attempts against that invoice. They
never create orders or reuse a previous provider operation.

## Payment persistence and ownership

The service owns each transaction and decides which status transitions are
valid. Repositories bound in `PaymentServiceProvider` handle scoped reads and
locks. A manual capture resolves the tenant ID, locks that tenant, then locks
the payment under that tenant. Replaying a completed capture follows this
sequence once and returns the paid row.

Checkout reads the surviving orders' gross amount and tenders together.
Drafts use that gross amount. Issued invoices use the numbered invoice total
less posted credits. Wallet and gift cards reduce the remaining amount.
For pricing snapshots from version 4 onward loyalty also reduces it. Earlier
snapshots already include loyalty in the order total. COD dispatch and
cancellation use that same calculation for the remaining orders.

Before contacting a gateway, checkout verifies that each live order belongs
to the invoice customer and uses the invoice currency. A mismatched order
or refused allocation rolls back the entire attempt. Hosted checkout reloads
the buyer and the buyer's orders within the store. Shipping and billing use
the first order's address snapshot, ordered by order ID. A missing address
produces an empty provider field.

Direct system credit records the paid order and the payment in the same
transaction. The expiry worker defers an unsuccessful inquiry write until
a later run. Only persisted attempts count toward the review limit.
Reconciliation checks both payment and intent ownership before a provider
lookup. An ambiguous callback stays unassigned for review. A replay can mark
only a receipt belonging to its locked tenant as processed.

Regression coverage lives in [invoice payments](Tests/Feature/InvoiceLevelPaymentTest.php),
[manual capture](Tests/Feature/ManualCaptureTest.php), [webhook processing](Tests/Feature/WebhookProcessingTest.php)
and [reconciliation](Tests/Feature/ReconciliationDeskTest.php).

## Tenant gateway list

`GET /api/tenant/v1/payment-gateways` requires `payment-gateways.show` and always uses the signed-in tenant. The query accepts `search` (up to 500 characters), a `provider` wire name from `PaymentGatewayProvider` and `isActive` (`true/false`, `1/0`, `on/off` or `yes/no`). Internal numeric provider codes are invalid. A valid provider with no configurable gateway returns an empty page.

Use positive `page` and `per_page` values. Page size defaults to 15 and is capped at 100. Both `perPage` and `is_active` are accepted aliases. Invalid filters return 422 with field errors. See [gateway query tests](Tests/Feature/PaymentGatewayQueryTest.php).

## First attempt

1. During checkout, record the order events and call
   `PaymentOperationInterface::stage` in the same transaction as the invoice.
   The row stores the chosen method, amount and unique merchant reference.
   There is no gateway traffic at this point.
2. After commit the request initiates the payment. If the process stops before
   initiation, `payment-checkout-outbox` runs each minute. Its tenant jobs
   recover work older than two minutes. A missing notification receipt also
   triggers redelivery of order-placed events. The notification module keys
   delivery by tenant, recipient, channel and source, with one checkout source
   for the buyer and a separate source for each staff order. Webhook events
   additionally have a unique tenant and event key.
3. Under tenant and invoice locks, the first allocated payment intent binds
   the operation to that intent. The operation reference is passed through
   the existing Paymob merchant reference field. The lock and database link
   arbitrate concurrent workers even if their cache leases expire. Manual and
   zero-balance settlements are entirely local. The online call begins after
   the intent transaction commits.
4. A pre-provider rejection marks the operation blocked. The job cannot
   resubmit it. The buyer may explicitly resume an eligible invoice. A
   successful online response publishes the payment and its hosted action.
   An exception after initiation or an interrupted publication leaves an
   unresolved intent, which blocks all other payment methods.

When a customer cancels one vendor's order before COD collection, the
cancelled payment remains on the ledger. The cancellation handler can
replace it only while that same attempt is still the last one. The new
amount must match the surviving orders and be lower. A zero balance settles
locally. This adjustment does not reopen the checkout.

## Recovery

Checkout lists and replays read local state only. With authenticated buyer
or valid guest proof, `GET invoices/{invoice}/payment-status` checks payment
progress and may inquire about a pending transaction. The response includes
`can_retry` and `retry_deadline`. `POST invoices/{invoice}/resume-payment`
may start a payment only in the ready state. The account endpoint
`GET invoices/{invoice}/payment-action` returns the current action. Use
the existing authenticated or guest route prefix. The guest method list
is limited to cash on delivery.

The list summary contains only the local payment status and retry flag.
A pending hosted link can be resumed while valid. Polls use a shared
30-second cache entry per tenant and payment to limit provider requests.
After the gateway is disabled, the worker will not switch payment methods
or silently retry a rejected attempt when the gateway is enabled again.

For an unpublished hosted attempt the maintenance sweep opens a
reconciliation case. Once the case is at least ten minutes old, the sweep
attempts a read using the recorded provider ID or the exact original
merchant reference. Only evidence matching the merchant account, attempt,
amount and currency can settle the invoice. Unavailable evidence stays in
review. Never release an unresolved attempt by clearing the operation,
expiring a guest credential, or retrying the provider create call.

A hosted page expires after `PAYMENT_ONLINE_ATTEMPT_TTL_MINUTES` (default
60). An expired page cannot be resumed. The expiry job queries the provider
and stops automatic inquiries at `PAYMENT_EXPIRY_INQUIRY_MAX_ATTEMPTS`
(default 10). Unknown outcomes stay pending and require review.

A verified decline starts the configured `PAYMENT_DECLINE_RETRY_WINDOW_HOURS`
(default 24) once. The first decline fixes the deadline. After the deadline,
the reconciliation sweep cancels unpaid orders, releases remaining holds
and cancels the invoice. A missing stock or wallet hold, frozen fulfillment
terms or an unresolved or settled payment can close eligibility earlier.
Capture after cancellation follows the existing late-capture review and
refund path. Provider lookup and deduplication reduce duplicate effects.
They cannot guarantee exactly one provider charge.

For Paymob refunds, only a boolean decline with no pending signal can
confirm non-execution at dispatch. An unreadable response, an unrecognized
success flag or a pending outcome leaves the refund under review. A later
inquiry must identify the requested refund transaction and match the amount
in minor units. Keep the amount reserved until the provider outcome is known.
The [refund evidence tests](Tests/Feature/PaymobRefundEvidenceTest.php) use
simulated provider responses and never send live refund requests.

The [local Paymob simulator](Tests/Feature/TestPaymentAdapterTest.php)
returns no provider evidence for order, reference or saved-card inquiries.
It rejects recurring charges before creating an order. These operations
never contact Paymob, even if the gateway has credentials. Production
does not select the simulator.

Verified callbacks retain the transaction fields needed for normalization
and the signed observation receipt. The webhook sweeper claims one retry
per event and backoff interval, starting after ten minutes. Processing
locks the receipt before applying any transition. A later decline cannot
undo a capture. A mismatched or additional capture goes to review.
An unmatched, unsigned callback cannot settle a payment on replay. It
requires independent matching provider evidence.

## Operations

* Apply `2026_12_23_010000_create_checkout_payment_operations_table`
  before deploying the updated checkout and payment services. Existing
  invoices keep their original intent and payment history. No synthetic
  operation is backfilled. The ordered module migration runs Payment before
  Invoice, so the operation references the invoice by tenant and ID.
* Keep the scheduler and the maintenance, critical and default queues running.
  Alert on initial operations without an intent or block after several
  minutes, missing notification receipts, stale hosted attempts and open
  reconciliation cases. Investigate using tenant, invoice and operation IDs.
  Do not log gateway payloads, hosted URLs or customer contact details.
* Retain operation references as long as the corresponding invoice and
  payment evidence. To roll back, pause new checkout and payment mutations,
  let workers drain, reconcile uncertain attempts and preserve the operation
  table. Restore a compatible application before resuming writes. Only use
  the down migration after preserving all receipts and when no worker or
  client can still rely on them.

The payment suite uses the local gateway simulator and a stateful HTTP
fake. It exercises dropped responses, duplicate delivery, reconciliation,
the decline window and hold release without contacting the provider.

## Gateway lifecycle

Deletion locks the tenant before the gateway, matching payment initiation and credential replacement. A Paymob hosted intent also protects the gateway while the first payment is pending. Deactivate gateways with history to retain credentials for refunds and delayed callbacks. A rejected create, update or delete cannot produce a success receipt. [Gateway tests](Tests/Feature/PaymentGatewayCrudTest.php) exercise rejected writes, config redaction and open attempts.
