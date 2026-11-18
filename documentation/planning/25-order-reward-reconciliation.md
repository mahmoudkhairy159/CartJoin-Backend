# Order rewards after collection and refunds

Status: local implementation and event/schedule cutover complete; financial regression, bilingual guide rendering and publication gates in progress. Not yet pushed or deployed. The prior dispatch-credit feature is published as
backend b8e35c9a and client docs 4d5c8f5. This feature must finish its own tests,
English/Arabic guides and master publication before another feature begins.

## Required business result

A real registered customer earns only when a tenant-owned purchase has physical
delivery and completed, unheld settlement. Delivery alone never collects COD.
Later COD collection must resume qualification without a fabricated second
OrderDelivered event. Account identity is global; loyalty balances and purchases
remain tenant-owned. Original customer tenant_id is not an authorization filter.

Payment may arrive before delivery, after delivery, after a refund, or before a
settlement-recovery job. Event order cannot change final rewards. Use locked fresh
Order facts and retained delivery/test evidence, never a serialized event model.
A test delivery marker remains excluded when a later event omits test metadata.
A paid test payment also cannot qualify real loyalty credit.

## Durable work now under controlled tests

Loyalty-owned request/reconciliation contracts and repository acquire tenant then
Order locks and retain one tenant/order work row. An input fingerprint covers
financial state, physical/test facts, purchased lines and settled refund evidence.
Only changed facts reset failure attempts; duplicate events do not reset the
five-attempt attention budget. Source and processed hashes are separate. A later
payment/settlement change remains eligible after an earlier unpaid observation.
Named critical work, bounded maintenance scanning and sanitized error classes
support recovery from missed events or enqueue failure. Synchronous delivery/payment/refund subscribers now retain work; a five-minute tenant-aware repair schedule recovers changed/missed sources. Migration235300 is applied to local MySQL and the named isolated preview; producer counts and Order lifecycle hashes were verified unchanged.

The controlled port holds gross earning and already-settled refund compensation
inside one transaction. Earlier redemption restoration no longer suppresses a
later earned-point reversal: effects deduplicate independently. Frozen line
vendor_id includes null store ownership. Empty/excluded lines cannot create a
first-order bonus. Targeted tests now cover full bonus reversal, bonus-only anti-repeat, cumulative monetary/rail refunds, negative floors, backing-hold release, preserved safe holds, future debt offset and ledger reconciliation.

## Implemented financial rules

1. Monetary refunds must reduce qualifying monetary value even when physical
   quantities do not change. Quantities alone cannot represent a price adjustment.
2. Split refund rails cannot count the same physical returned units twice. Use
   canonical producer quantities or command-level settlement, preserving distinct
   actual monetary legs.
3. Calculate cumulative retained spend and recompute points with the original
   snapshotted earn/tier rational ratios and floor order. Reverse the difference;
   per-refund rounding must not allow a series of small refunds to retain rewards.
4. Retain the new award's original customer-paid item basis, tax/discount funding,
   loyalty-funded value and quantity. Order-level coupon/loyalty/shipping amounts
   must be allocated consistently. Historical awards without that basis need an
   explicit compatibility rule, not fabricated historical snapshots.
5. Restore redeemed points independently and exactly once. Complete restorations
   before evaluating earned-point floor capacity in the same transaction.
6. A full return/refund removes its purchase's first-order bonus exactly once.
   A fully refunded purchase before qualification must not create new rewards.
7. Respect configured negative floors. Preserve account/lot/reservation invariants
   if earned points were spent or reserved, block redemption while negative and
   retain restricted risk evidence for capped or otherwise unreconciled clawback.
8. Freeze each successfully committed award decision. Later programme changes
   cannot silently re-award previously excluded or zero-value lines.

## Integration and acceptance gates

- Implemented synchronous durable scheduling subscribers for genuine delivery, settled
  payment and settled refund signals; use tenant-aware workers for actual work.
- Implemented missing/changed-source repair from actual tenant purchases, including paid
  COD and settlement recovery, without replaying physical history.
- Verify external enqueue failure, source rollback, retries/attention, cross-tenant
  and global-customer isolation, immutable test receipts, and late plain events.
- Cover refund-before/after earning, earlier redemption restoration, multiple
  rails, cumulative fractional refunds, full bonus removal, negative balances and
  active holds, tier/qualification counters, absent programmes and duplicate jobs.
- Reconcile ledger/account/lot/reservation projections after each financial case.
- Test affected existing Loyalty, Order, Payment, Refund and invoice flows; review
  the existing customer/tenant/admin loyalty views and any new attention evidence.
- Update EN/AR guides and relevant diagrams/media, verify them, then push all
  affected repositories to master. Do not begin another feature first.

Automatic Shipping fulfillment remains off. No live provider or deployment work
is included in this development feature.

## Current verification checkpoint

Targeted reconciliation/subscriber suite29 passed87 assertions; operator API authorization/validation/tenant404 case1 passed6 assertions. Initial full Loyalty run passed81 with one provider naming warning; the provider was renamed and targeted tests pass cleanly. Expanded final financial regression remains running and is the publication gate; do not report it as passed until its result is recorded. Tenant development build passes. English/Arabic live browser checks verified real empty attention state and read-only Refresh, with no console errors. New screenshots show the actual empty demo state, not fabricated failed orders.

Tenant manual retry is restricted to the existing reconciliation permission, requires an investigation reason, retains immutable test provenance, and records a Loyalty audit event. Up to50 failed rows are exposed through an allowlisted resource; no private error strings/source fingerprints are returned. Source rollback leaves no work/job; queue transport failure retains retryable work. Working database schema updates were additive only.


### Final local validation (before publication)

Full current Loyalty suite:101 passed329 assertions (`loyalty-final-verified.log`). Capped clawback→cancel-other-purchase reuse guard:2 passed17 assertions (`loyalty-capped-reuse.log`). Existing Invoice paid-listener fixtures were corrected to real stocked variants and integer bulk status codes;7 passed34 assertions. The earlier financial baseline reported409 passed and those2 invalid-fixture failures; it is not represented as a clean final all-module run. Final Invoice regression after the physical cancellation capability change passed106 tests522 assertions. Owned Order suite passed111 tests367 assertions with3 opt-in MySQL skips. GiftCard lock ordering was additionally proven on two actual InnoDB connections:1 test3 assertions, random-prefix disposable tables, application financial fingerprints/counts unchanged.

Canonical Order paid-basis2 and Refund producer dependency now have29 focused regression tests62 assertions plus a true Checkout→Refund test10 assertions. Wallet/GiftCard attached obligations use the same retained handoff boundary; their owned regression gates are recorded in their planning documents. New payouts/provider activation remain outside this development checkpoint. Root will update publication identifiers only after all affected frontend/docs gates finish.

Known older named-preview enum failures were pending existing Coupon161000 and Payment161010 migrations. These were applied to the exact isolated SQLite preview after a consistent backup, with normalized semantic hashes of money/enum state and dependent row counts unchanged. No source workaround, guessed enum mapping, reset or reseed was used.
