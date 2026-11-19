# Retained merchant commerce milestones

This internal Order/Payment source supports the merchant lifecycle report. It does not create customer analytics, change payment amounts, settle orders, or activate any provider.

## Ownership and contract

`MerchantLifecycleCommerceReadInterface::forMerchant(tenantId, vendorId, inceptionAt, knowledgeAsOf)` reads one tenant business or one approved vendor workspace. Tenant context must be absent for an authorized central worker or match the explicit tenant; a mismatching context returns 404. Vendor filtering uses the retained original placement owner, before pagination. Customer signup attribution is never an ownership or eligibility filter.

The return value contains independent `funded_purchase`, `complete_dispatch`, and `complete_delivery` facts; unique sorted UTC `activity_months`; and coverage. Each fact exposes `state`, nullable `occurred_at`/`recorded_at`, `first_proven`, and `coverage_complete`. Clocks preserve six fractional digits. The observation cutoff is exclusive. `observed` does not automatically establish the first-ever milestone or a supported latency.

## Full funding at the producer

The Payment-owned `MerchantFundingReadInterface::forOrders` accepts at most 200 original child order IDs and reads immutable journal decisions. It never recomputes historical qualification from current payments or orders. At a new paid capture or first settlement, after the existing cohort evidence is retained, the producer invokes the canonical full-purchase funding decision and freezes its original invoice/order target and settled child membership.

A qualified receipt records when the platform first had all required financial proof, not an earlier bank timestamp. Split purchases require the complete qualifying umbrella invoice and its settled children. Unpaid COD, free orders, uncommitted tenders, partial/unsettled funding, and a payment aimed at the wrong sibling cannot establish this milestone. A failed test attempt does not contaminate a separate genuine capture. A captured test is excluded. Ordinary touches, refunds, and later administrative edits do not backfill or replace the original qualification receipt.

`MerchantOrderFundingObserved(tenantId, orderIds)` is an ID-only after-commit notification for retained non-unpaid observations. It is a recheck hint, not proof of payment or guaranteed delivery. Consumers recheck the journal and the Order-owned original owner/test provenance at the same cutoff; bounded repair scans can recover lost notifications. The first frozen funding state remains separate from later-known test/provenance uncertainty.

## Whole-order physical proof

Physical milestones require an actual immutable `OrderFulfillmentReceipt` for whole dispatch or delivery. The source validates its normalized frozen quantity snapshot, hash, and seller against the original order owner. Mutable order status or a partial shipment alone is not proof. New receipts retain precise occurred/recorded clocks in additive nullable columns. Existing second-resolution receipts are not backfilled or assigned invented fractions: they can establish an observed physical milestone without supported exact first latency. A dispatch with unknown occurrence time is observed with a null clock and incomplete physical timing.

A known test physical receipt excludes its original order at the observation cutoff. Precise receipt times are used where available; legacy evidence retains its conservative second-resolution boundary. Evidence learned later never leaks into an earlier cutoff.

## Coverage and retention

Forward rollout receipts delimit supported history. Merchants whose inception predates a required source have unknown absence and cannot acquire a proven first milestone merely because a later observation exists. Missing placement, invoice binding, funding provenance, or clock evidence remains unknown rather than becoming zero activity.

`coverage.activity_complete` describes the funded activity history independently from physical timing. A missing dispatch clock can make overall `coverage.complete` false while valid funded purchase months remain complete for retention. Tests and unknown coverage are diagnostic counts, not additional denominators or unique merchants.

Reads use keyset pages of at most 200 with no hard lifetime history truncation. Payment provenance likewise reads bounded pages instead of replacing histories above 4,000 observations with a fabricated fallback. Financial and physical journals participate in their producer transaction, so rollback removes the corresponding observations. Existing orders, money, tenders, and previous receipt clocks remain intact.

## Schema and rollout

Payment migration `2026_11_19_100200` creates the funding rollout, observations, immutable child membership, and first-qualified child receipts. Order migration `2026_11_19_100201` adds precise receipt clocks and a forward physical coverage boundary. Both have working reversals; neither migration backfills historical financial or physical proof. Runtime producers tolerate the new schema not yet being installed. Applying schemas or deploying providers is a separate operational step.

## Verification

Focused PHPUnit source tests exercise actual guarded centralized-customer split checkout, manual capture, each child settlement, complete physical producer transitions, precision/cutoff ordering, test provenance, immutable ownership, missing history, rollback, and migration reversals. Serialized report and end-to-end dashboard acceptance remain separate integration gates.
