# Recorded order operations: dispatch and cancellations

Development implementation checkpoint · 19 November 2026. This feature follows
the published shopping-funnel checkpoint. Retained reporting, the three staff
dashboards and bilingual guides have local implementation and acceptance evidence.
This is not a live-pilot or provider-activation claim.
The approved Store/Marketplace roadmap requires period performance monitoring;
the current per-order MarketplaceOps queue does not supply those populations.

## Business outcome and scope

Help operators compare recorded dispatch progress, cancellations and accepted
dispatch commitments without confusing child orders with customers, invoices,
money or seller fault. Admin and tenant reports include both first-party
`vendor_id = NULL` and vendor child orders. Vendor reports contain only that
seller's frozen participation in its currently approved workspace.

Storefront remains the tenant's isolated purchasing interface. No customer-facing
operations report or global CartJoin catalog is introduced. Central customer
identity and signup-only `users.tenant_id` attribution remain unchanged.

Three populations must remain distinct:

1. Orders placed during the selected days: lifecycle, recorded dispatch and
   observed cancellation share as of the saved cutoff.
2. Cancellation events occurring during those days: event counts, including
   orders placed outside the window; never a percentage over unrelated placements.
3. Accepted vendor dispatch commitments due during those days: recorded timeliness
   against the original deadline, independent of the placement-day population.

## Dates, observations and coverage

`from` and `to` are inclusive UTC days, at most 93 days, ending no later than
yesterday UTC. Default: the last 30 closed UTC days. Each generation freezes an
exclusive 00:00 UTC observation cutoff at request time, its window, scope and
definition version. Delayed workers do not extend that cutoff.

Occurrence and observation times are separate. A fact must have been retained
strictly before the cutoff; a backdated occurrence learned later cannot change
an earlier snapshot. All state, ownership, policy, physical and test evidence
must respect the same knowledge boundary. Equal-precision ambiguity is unknown
unless retained sequencing or a source-owned proof establishes ordering.

Essential operational facts do not inherit optional browsing consent, its24hour
journey horizon or180day raw-data expiry. There is no arbitrary30day cancellation
truncation. Existing mutable status, ownership, comments, updated timestamps or
today's shipping assessment cannot manufacture missing historical observations.
Describe rollout and legacy gaps explicitly; unknown is neither zero nor a breach.

## Cancellation and lifecycle rules

The placement population is distinct committed child orders with retained
placement and original ownership proof. Failed placement and rolled-back children
do not count. A split invoice can contribute multiple operational orders.

The first valid retained cancellation counts once, even if more than30days after
placement. The primary percentage is **observed cancellation share at cutoff**,
not a forecast or a final cancellation probability. Open orders remain in the
placement population; a later cutoff can legitimately show more cancellations.
Zero or incomplete denominators produce a null percentage. Unknown actor category
does not invalidate a known cancellation, but remains unknown attribution.

Expose pre/post-confirmation cancellation and frozen initiation categories:
vendor, tenant, platform, customer, system and unknown. Vendor-owned does not mean
vendor-initiated; vendor initiation does not establish fault. Only a verified
system producer can identify a system cancellation. A missing actor is not proof
of system action. Actor deletion and verified guest ownership changes cannot
rewrite the saved category. No private free-text reason or actor ID is exported.

Replay immutable lifecycle observations to partition the placed cohort into
open, terminal-at-cutoff and unknown, with source status counts. Terminal-at-cutoff
does not predict future refund/return outcomes. Refunds are not cancellations and
do not erase dispatch. A contradictory or incomplete stream stays unknown.

## Dispatch and service commitments

All placed first-party and vendor orders participate in dispatch progress and
supported latency samples. Whole-order SHIPPED proof is authoritative: a label,
one parcel or delivery-only evidence cannot invent an exact dispatch time.
Report whole-order recorded dispatch, exact/unknown time, known incomplete
dispatch and unknown state separately. Durations require both supported causal
instants. Publish sample counts and a declared percentile method; do not replace
missing times with label, record creation or update time. Percentiles use the
nearest-rank method: sort integer-second durations and select one-based rank
`ceil(percentile * sample_count / 100)`. Empty samples return null; the report
always includes the qualifying sample count.

SLA timeliness has its own due-date cohort and uses the original accepted vendor
policy, confirmation and due clock. There is no universal48hour SLA. Source audit
found no first-party dispatch commitment setting; editable shipping ETA is not
one. First-party orders therefore remain visible as explicitly unmonitored for
SLA purposes, with their cancellation and dispatch progress still available.
Vendor no-policy, disabled-clock, missing-confirmation and missing-projection
reasons must also remain visible rather than disappearing from coverage.

Count due commitments, supported pre-deadline cancellations excluded from
timeliness, the adjusted assessed population, on-time dispatch, late dispatch,
overdue without recorded whole-order dispatch and unknown outcome. An exclusion
requires proof of cancellation before/on due time without prior physical handoff;
ambiguous ordering is unknown. A cancellation after the deadline never erases
an already missed recorded commitment. Dispatch exactly at the deadline is on
time. Final overall timeliness is unavailable with incomplete relevant evidence
or a zero denominator. This is recorded operational evidence, never an automatic
seller penalty, ranking, warning, payout hold or approval change.

## Original purchase group and verified guest ownership

Checkout creates its child orders before linking them to an umbrella invoice.
A creation observer alone therefore cannot freeze the original invoice ID.
Invoice issuance must call the Order-owned binding port after its actual bulk
links, within the same transaction. Retain a separate append-only binding and
its independent recording time; do not overwrite original placement. Bounded
binding batches must not impose a new seller-count limit on checkout. Failure
must roll back the invoice and links together. Legacy issuance stays supported
but cannot manufacture a proven historical placement binding.

Keep the original buyer ID private in source evidence for actor verification;
never export it. A verified guest claim can legitimately change the live buyer.
Use Cart's retained OTP-verified claim proof to establish that a later customer
actor is the original guest's verified successor. An arbitrary buyer update is
not a claim. Freeze the actor category at its real producer so later claim,
account deletion or metadata edits cannot rewrite an earlier cancellation.
Customer signup-only tenant attribution remains irrelevant to this ownership.

Operational payment provenance is separate from complete funded-purchase
classification. Retain append-only capture/group/test observations with an
independent exclusive knowledge boundary and Payment-owned collection-start
metadata. Non-test provenance requires a placement recording strictly after
that collection began; a later live capture cannot rule out an earlier capture
that was not retained during rollout. Positive partial captures can identify
test activity without full settlement. Unpaid/COD orders remain operational
orders. A trusted captured test observation before cutoff is sufficient even
when its exact financial occurrence time is missing; it does not supply a
financial latency. A supplied occurrence after its own observation is
contradictory. Failed test attempts alone do not taint a separate genuine capture.

## Immutable physical timing refinement

Order SHIPPED receipts retain manifest reference/revision, item quantity/hash,
test flag, nullable occurrence and independent recording time. They do not retain
all parcel/allocation/evidence IDs. Shipping's immutable matching SEALED event
retains original parcels, allocations and quantities and can provide that binding.

A Shipping-owned historical reader must match tenant/order/manifest/revision,
validate that retained seal against the Order receipt's frozen items, and evaluate
only those original parcels using trusted immutable evidence known before the
requested cutoff. Never load today's refunds, manifest or allocations to refine
that original decision. Later-retained backdated DISPATCHED evidence may establish
an earlier unknown clock only when every required original parcel is proven and
the physical time is between placement and the original decision's recording
time. The original receipt is never overwritten. Missing/ambiguous seals, owner
or quantity mismatches, test/live changes, contradictions and missing exact parcel
times remain unknown. New report definitions cannot silently reinterpret old
saved snapshots.

## Producer and module ownership

- **Order:** forward immutable placement, original nullable vendor ownership and
  lifecycle receipts, recorded transactionally at real Checkout/manual/payment
  confirmation and manual/system cancellation producers. Freeze verified actor
  category and source provenance, deduplicate retries and preserve rollback.
  Own bounded, allowlisted placed-cohort and cancellation-event readers.
- **Shipping:** historical dispatch timing from the frozen seal and immutable
  physical evidence, including defensible later refinement. No current locking
  assessment is called from an aggregate report.
- **MarketplaceOps:** original accepted service commitment and explicit unmonitored
  observations, with independent recording boundaries. Retain append-only
  refinements where needed; mutable target rows are not historical truth.
- **Payment/Order source ports:** canonical trusted test provenance as of cutoff.
  Known captured test or physical test facts may exclude an order. A failed test
  attempt alone cannot poison a separately genuine capture. COD need not be paid
  to enter an operational order population.
- **Reports:** bounded reads, aggregation, queued generation/snapshot/export and
  staff APIs. Never change commerce, policy, consent, identity or physical state.

New tenant-owned records use the classified tenant trait plus explicit repository
predicates, reversible module migrations, one-based tinyInteger enums and0/1
tinyInteger flags. No business logic enters root `app/`. Read ports must reject a
conflicting resolved tenant and support only the designated central read context
for platform-wide workers. Vendor predicates apply before pagination limits.

## Staff wire and work lifecycle

Use dedicated `/api/{admin|tenant|vendor}/v1/reports/order-operations` routes:
snapshot GET, POSTgenerate, generation status, POSTexport, export status/download.
Reuse separate `reports.show`, `reports.generate` and `reports.export` permissions
with existing role guards. Admin optional `tenantId` is query-only; tenant and
vendor scope is resolved context, never a request-body choice.

The versioned snapshot contains `population`, `cancellation`,
`cancellation_event_counts`, `lifecycle_as_of`, `dispatch`, `sla` and `coverage`,
each with its population basis and explicit availability/completeness. Rates are
decimal strings or null; timestamps name UTC/cutoff. Never expose customer/staff
identifiers, contacts, tracking secrets, private comments or another seller's
population. Global sums are child-order counts, not unique customers.

Generation and export have durable idempotent scope/window/cutoff/version keys,
bounded3attempts with backoff, dispatch-loss reconciliation, worker fencing and
monotonic publication. GET is lightweight. Exports are actor-private for24hours,
with current permission/workspace checks at request, worker, status and download;
responses remain private/no-store. Cleanup metadata must survive owner deletion.

## Acceptance and release gates

1. Real producer tests: first-party and split-vendor placement, confirmations,
   all cancellation paths, failed placement/rollback, idempotent replay and
   immutable actor/owner history after deletion or guest claim.
2. Historical tests: UTC boundaries, later-retained backdated facts, incomplete
   legacy source, original policy acceptance/equal-second ambiguity, no invented
   clock, frozen-seal refinement and later manifest/refund changes.
3. Business math: no30day cancellation loss, cohort versus event-date counts,
   open/terminal/unknown partition, zero denominator, pre/post-due cancellation,
   exact-on-deadline, multi-parcel whole dispatch and unsupported timing samples.
4. Isolation and provenance: wrong tenant404, first-partyNULLownership, frozen
   vendor predicates, revoked workspace, trusted test exclusion without tainting
   genuine funding, no customer-origin scoping and no private-data export.
5. Work lifecycle: broker loss, retries/leases/fencing, stale worker, private
   downloads, expiry and deleted-owner cleanup without blocking unrelated files.
6. Relevant commerce regressions, all three staff UI builds/tests and actual
   English/Arabic browser generation, scope, exports and responsive checks.
   Customer checkout regression establishes that source integration preserves
   shopping; it does not create a customer analytics dashboard.
7. Contextual English/Arabic guides, actual synthetic screenshots/captioned
   walkthroughs, rendered playback, reviewed development schema application and
   verified scoped master publication before the next feature begins.

Live deployment, provider activation and contractual/commercial pilot acceptance
remain separate. Merchant lifecycle analytics and the remaining roadmap gates
are not completed by this report.


## Development validation checkpoint — 19 November 2026

- Backend source checkpoint `f8946a00` includes the operational report and finite
  JSON dictionary normalization. The Reports suite passed 106 tests / 703
  assertions before the additional wire-boundary fix. The subsequent focused
  HTTP/export/retained-source regression passed 25 tests / 273 assertions;
  these overlapping runs are not additive test totals.
- Frozen source boundaries were also exercised through real split checkout,
  invoice binding, guest claim, payment evidence and sealed-parcel dispatch
  regressions. A customer whose first signup belongs to another tenant remains
  scoped by actual order ownership, not signup attribution.
- Admin, tenant and vendor production candidates passed 120 focused UI tests,
  app/spec TypeScript checks and code-generation checks against that source
  checkpoint. Source commits: Admin `d2f1780`, Tenant `98ea02d`, Vendor `03441e6`.
- Actual local browser checks covered all seven sections in both languages,
  different global/store/vendor denominators, vendor workspace clearing, private
  JSON download and empty dictionary objects. An empty day renders unavailable
  rates; an October placement cancelled 36 days later still counts in its
  placement cohort while its event belongs to November. Three Arabic 390px
  dashboard checks retained page width and keyboard-scrollable timing regions.
- Bilingual client guides use 24 actual synthetic-preview screenshots and six
  captioned 24-second guided screenshot clips. Every native player reached its
  24-second end with no media error; localized captions loaded and appeared.
  Chapter selection, screenshot enlargement, Escape dismissal and Arabic mobile
  guide layout were checked. These are screenshot sequences, not continuous
  recordings, real payments, real carrier work or live performance evidence.
- Existing MySQL received only the four scoped additive migrations, without
  reset or reseed. The 307 pre-existing business tables retained their rows and
  columns; ten new evidence/report tables and the intended migration entries
  were verified. Synthetic browser scenarios use a separate database.

No automatic seller penalties, ranking changes, payout holds or new first-party
SLA setting are introduced. Merchant lifecycle analytics, integrated connector
acceptance and final platform-wide roadmap gates remain separate work.
