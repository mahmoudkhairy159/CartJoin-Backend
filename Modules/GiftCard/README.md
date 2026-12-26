# Gift cards

GiftCard owns tenant-scoped stored value. Wallet owns the shopper's wallet balance.
The checkout applies gift-card tender after discounts, tax, and shipping, then applies
authorized Wallet tender. The buyer confirms the external remainder shown by the
quote. A zero remainder uses Payment's system-credit settlement.

## Persistence and replay

Services own transaction boundaries, lock order and replay decisions. The card
repository locks the tenant row inside the caller's transaction. The reservation
repository locks a matching operation before a retry can create another hold.
Purchase reversals use the purchase's tenant and identity, with the database
uniqueness constraint protecting repeated delivery.

Cart applications and delivery leases have separate tenant-scoped repositories.
Customer card detail limits ledger entries to the same store as the owned card.
A rejected save aborts the enclosing transaction, including any related balance,
hold, ledger, refund allocation, purchase or delivery changes. Private export
jobs check the original actor as well as the store and export ID before writing
the file or marking a failed attempt. Retries can resume outstanding exports.
Queue replay skips completed, expired, failed and pruned requests.

Reconciliation reads tenant-scoped totals through the evidence repository.
The operations repository rejects a finding if its run and case belong to
different stores. Case notification delivery reserves one key per case,
sequence, recipient type and recipient ID. The security service defers proof
telemetry until commit or rollback. The security repository records those events
and prunes expired rows for the selected store only.

Reconciliation reads journal entries, redemptions and holds in batches of
300 per card. Tenant-scoped left joins preserve missing links as findings.
Expired active holds share a physical handoff lookup per batch. Order totals
and missing payment evidence are read with each page of 200 orders, with one
additional allocation query for that page.

## Purchase and approval pagination

Customer cards, customer offers, the tenant approval queue and the platform
overview default to 15 rows. Customer and tenant purchase histories default
to 20. Each endpoint
accepts positive integers for `page` and `per_page` (or `perPage`) and caps
the page size at 100. Invalid paging returns HTTP 422 after authentication.
The signed-in actor and current store determine ownership. Platform staff
can narrow the overview with `tenantId`.

## Issuance and delivery

Tenant staff can issue a compensatory card to a recipient email or bind it to an
eligible store account. Staff actions record masked audit evidence. The approval desk
requires a separate approver above the configured issue or adjustment threshold.
A claimed or account-bound card is selected by public ID by its owner.

Email uses a durable delivery record and a short worker lease. The worker keeps the
encrypted credential for a retry and clears it after transport acceptance, terminal
failure, or cancellation. On ambiguous transport failure it retries the same code
with a stable message ID. A permissioned reissue replaces the previous code on the
same eligible unclaimed instrument. Use an explicit real transport via
`GIFT_CARD_DELIVERY_MAILER`. The default log mailer and mailer chains are ineligible.

## Tender, refund, and review

Checkout rechecks tenant, currency, ownership, lifecycle, expiry, and available
value while holding the authoritative locks. A reservation is consumed once. The
card's cached balance and signed ledger change in the same transaction. Scope and
guard pending physical obligations before releasing the associated backing.

Refund preserves the frozen original tender allocation. Gift-card-funded refunds
credit the original instrument or issue an account-bound replacement when the
original is terminal and the customer's store account is available. The refund
records the actual destination and excludes credits beyond the original capture.
A paid order with a rejected internal capture goes to Order settlement review.
Cancellation recovery only returns independently captured external funds.

## Operations

Platform admins can narrow the overview, reconciliation and security reports
with the optional `tenantId` query parameter. Each endpoint checks its own
permission before validating that the tenant exists. Omitting the filter
includes all tenants. The overview groups outstanding liability by tenant and
currency. Reconciliation reads each tenant's latest successful run. Security
counts include quarantined cards that are excluded from outstanding liability.

The maintenance schedule runs reservation expiry every five minutes, card expiry
hourly, and tenant reconciliation daily at 02:30 UTC, with on-demand runs also
queued. A persisted run covers ledger continuity, current balances, holds,
frozen payment allocations, refund legs, and purchased-card activation.
Finance closes retain per-currency opening, movements, and closing liability
for the prior UTC day. Assign an exception, review the source evidence, recheck
the affected tenant, then verify the correction before resolving it. Use approved
compensating movements for corrections that change stored value.

The security desk aggregates failed proof attempts, unusual spend or issuance, and
staff changes using masked evidence. Notifications go to authorized staff, with
escalation for unacknowledged high-priority cases. Case commands are
permissioned and versioned. Gift-card CSV exports are private, tenant-scoped,
and short-lived. The queue worker needs `critical`, `maintenance`, `exports`,
and `default`.

## Paid digital pilot

`GIFT_CARD_PURCHASES_ENABLED` is off by default. Before enabling it, configure a
non-logging delivery mailer and active purchased-card policy, and verify an
enabled hosted Paymob method. Define storefront offers in the Tenant Dashboard.
A purchase creates a tenant-owned digital order line and standard invoice without
shipping or inventory. Activation requires matching captured Payment and frozen
order allocation evidence. The order must represent a gift-card sale to the
same buyer on the same invoice for the same total. The locked card must be pending and unfunded
and match the source, currency, face value and recorded purchase links.
The payment goes to finance review on a mismatch, and delivery stays on hold.
Review may suspend only the card tied to the purchase. Gift-card sale funding is excluded
from merchandise revenue and profit.

A complete original-payment refund can reverse an eligible unused paid card. The
card is held while the payment refund is pending. Definitive non-execution releases
that hold. Ambiguous failures and late payments go to review. A second operator
reviews processor evidence for reported chargebacks. Confirmed chargebacks write
off any unused balance and preserve already-spent value as a finance exception.
This pilot uses an operator-reviewed chargeback process.

## Upgrading existing installations

The schema bridge restores the legacy security and ledger columns for installations
that missed the original additive migrations. It preserves these baseline columns
during rollback. Verify schema and queue coverage first, project and quarantine
legacy records tenant by tenant, then reconcile funded balances. The
`gift-card:scrub-legacy-codes` command reports counts by default. Execution clears
only verified plaintext rows and requires an explicit option for reviewed
quarantine. Keep the existing digest key available while legacy cards remain
redeemable. New issuance can select version 2 using
`GIFT_CARD_CODE_DIGEST_VERSION=2` and `GIFT_CARD_CODE_DIGEST_KEY_V2`.
