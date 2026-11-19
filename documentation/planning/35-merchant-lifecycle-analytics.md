# Recorded merchant activation and lifecycle

Implementation contract · 19 November 2026. Follows the published operations
checkpoint (`31f9ce70` backend, client guides `06c66dc`). Source components and
actual seven-port integration are implemented and under final verification.
Dashboard integration, schema application, bilingual media and release acceptance
remain incomplete; this feature is not released. The approved phase-five roadmap
requires onboarding progression, time to first commercial milestones, billing
recovery and retention.

## Business populations and dashboard boundaries

Keep three units independent: submitted applications, provisioned tenant
businesses, and first-approved tenant/vendor workspaces. An application is not a
business; a global vendor approved in two stores contributes two workspaces.
Reapproval, subscription renewal and mode changes never restart inception.

Admin can select platform or tenant scope. Tenant staff see their own business
and its vendor-workspace aggregates. Vendor staff see only their own currently
approved workspace: no tenant applications, owner login, subscription episodes,
store totals, other sellers or other workspaces. Customer signup attribution
(`users.tenant_id`) is irrelevant. Storefront remains the isolated tenant shop.
The separate public platform does not receive private merchant reports.

Public visitors who never submit an application are not measured. Application
progress starts at a retained submission and reports actual submitted,
provisioned and rejected observations. No invented review/approval stage, abandoned
form count, inferred withdrawal or final drop-off probability is permitted.
Open/not-yet-advanced, terminal and unknown remain different outcomes.

## Time, history and provenance

Select one to twelve inclusive UTC inception months, default the last twelve
including the current month. Freeze an exclusive start-of-today UTC knowledge
cutoff when generation is requested. The current month is partial. Delayed work
does not extend the cutoff. Both occurrence and independent recording times must
precede it; late backdated observations cannot rewrite earlier knowledge.

Inception selection does not truncate later milestone history: read qualifying
observations through the cutoff. First-ever durations require a proven baseline
and complete relevant forward history. Known observed milestones can remain
visible with incomplete history, but cannot claim a proven first-ever time.
Missing, legacy, contradictory or future clocks are unknown, never zero.

Collect immutable forward receipts in the owning module and transaction. No
backfill from mutable last_login_at, published_at, current subscription/status,
today's shipping ETA or current setup flags. Preserve explicit rollout and
unknown-baseline diagnostics. Ordinary essential operational collection is
independent of optional shopping measurement permission and retention periods.
Trusted test evidence is excluded. Failed test attempts alone cannot poison an
independently qualifying genuine capture. Neither source nor UI may accept a
client-controlled test flag as provenance.

## Activation milestones

Milestones are independent, not a forced nested sales funnel:

- First successful owner access: actual tenant-owner authentication after JWT
  and post-authentication gates, not customer login or mutable last-login state.
- First recorded eligible offer: Product-owned proof of its canonical published
  offer predicate, including a positive-priced active variant and applicable
  commerce/participation/entitlement gates. A draft or activation request is not
  an eligible offer. Record delayed/scheduled eligibility at its supported
  observation time; do not invent its earlier onset. Distinguish observed-first
  from proven-first where history is incomplete.
- First qualifying funded purchase: retained successful commercial funding and
  actual settlement of the relevant frozen child order. An unrelated invoice
  sibling, package invoice, unpaid COD, free order or failed payment cannot
  activate a seller. Later refunds preserve the historical qualified event.
- First supported complete dispatch and first supported complete delivery:
  separate Order-owned whole-order physical receipts with frozen seller and
  quantities. Delivery is the successful-shipment milestone; dispatch alone,
  editable status or a carrier label cannot satisfy it. Missing physical time
  may establish an observed fact but not an exact latency sample.
- First reconciled vendor statement: workspace-only source-owned reconciliation
  success against an immutable currency-specific statement/hash and its actual
  ledger evidence. Closing, approving, paying or merely displaying a statement
  are not reconciliation. Reconciliation does not send money. Tenant businesses
  use the workspace section for this milestone; a Store-mode business is not
  required to generate a vendor statement.

Only qualified non-test scope-matching facts at/after inception contribute.
Expose supported sample counts and integer-second nearest-rank p50/p90. Never
replace missing clocks with generated/updated/label timestamps.

## Commercial activity and retention

Show the first twelve UTC calendar-month offsets from each inception cohort.
Activity means at least one qualifying funded purchase in that month, not login,
current active status, package payment or revenue. Count a merchant/workspace at
most once per cell. Refunds do not rewrite its historically qualified activity.

Keep two denominators explicit: activity share uses the known inception cohort;
repeat-activity retention uses only cohort members commercially active in month
zero. A merchant first active in month three can contribute to activity there,
but is not a retained month-zero merchant. Display both baseline counts.
Incomplete baseline history, open current months and future cells cannot have a
final percentage. Known counts remain visible with coverage/partial labels.

## Billing recovery

Billing episodes and event-date observations are separate from inception cohorts
and commercial purchase retention. One renewal-gap identity belongs to one
accepted original paid-term boundary, not each attempt or reminder. Freeze term
and grace boundaries when the term is accepted so a late scheduler cannot move
the logical onset. Timely renewal prevents a gap. Intentional term-end
cancellation and debt-free trial expiry are not renewal failures.

Keep initial payment failure and paid-but-unprovisioned exceptions in distinct
episode categories. Payment recovered and service restored are separate facts.
Positive genuine capture and an applied term must be causally bound to the same
episode/obligation; an unrelated later invoice or access_restored audit cannot
prove recovery. No-charge resolution, voiding and intentional cancellation are
not cash recovery. This report never claims a notice caused a recovery.

## Source ports and implementation ownership

Ports use bounded pages (maximum200), strict CarbonImmutable cutoffs, frozen
scope before limits, monotonic cursors and explicit coverage. Population rows
contain finite as-of summaries; page long streams instead of imposing a lifetime
200-event ceiling that permanently destroys completeness.

- Tenant `MerchantLifecycleReadInterface`: `inceptionsBatch` and `forTenants`;
  owns business inception and successful-owner-access receipts.
- Vendor `MerchantWorkspaceLifecycleReadInterface`: `approvalsBatch` and
  `forWorkspaces`; owns first approval, joining and retained workspace changes.
- Subscription `MerchantApplicationLifecycleReadInterface`: `applicationsBatch`
  (optional resolved tenant scope only through retained provisioning binding);
  owns application stage observations without contacts or private review notes.
- Subscription `MerchantBillingLifecycleReadInterface`: `episodesBatch` and
  `eventsBatch`; owns accepted terms, cancellation intent, causal funding and
  service application/recovery facts.
- Product `MerchantLifecycleOfferReadInterface`: source-owned eligible-offer
  observations and finite scoped earliest/coverage summaries.
- Order `MerchantLifecycleCommerceReadInterface`: frozen placements, qualified
  funding via a Payment-owned port, physical milestones and commercial months.
- SettlementPayout `MerchantLifecycleStatementReadInterface`: retained explicit
  statement reconciliation and finite scoped earliest/coverage summaries.

A neutral Core `RetainedEvidenceBatch` transports `items`, `next_cursor`,
`has_more`, `coverage`; it contains no cross-module business logic. Source-owner
interfaces and normalized rows are frozen before consumers integrate. Reports
must not query sibling models or reconstruct their private ledgers.

## Report wire and work

Dedicated `/reports/merchant-lifecycle` leaves under all three staff API prefixes;
existing `reports.show`, `reports.generate`, `reports.export` permissions.
Input `from_month`/`to_month` in YYYY-MM form, up to twelve inclusive months,
never future months. Report definition/key is separate from cohorts, funnels
and operations. Seven sections: `applications`, `businesses`, `workspaces`,
`activation`, `commercial_retention`, `billing_recovery`, `coverage`. Inapplicable
role sections state not-applicable rather than inventing zero populations.

Use queued generation, frozen scope/window/version/cutoff, three-attempt fenced
leases, dispatch-loss repair and monotonic snapshot publication. GET reads only
the matching stored snapshot. Private exports belong to the requesting actor,
expire after24hours, and recheck current permissions and tenant/workspace scope
at enqueue, execution, status and download. Nullable cleanup ownership metadata
survives owner deletion; no public export URLs or personally identifiable rows.
Finite dictionaries serialize as objects even when empty; lists stay lists.

## Acceptance and delivery sequence

1. Source receipts/ports with rollback, idempotency, real producer integration,
   legacy and strict occurrence/recording cutoff tests.
2. Aggregate/work/private-export tests through actual guarded HTTP, queued worker,
   persisted JSON casts and protected downloads for each role; wrong scope404.
3. English/Arabic staff pages with explicit units, missing/partial/unknown
   states, current setup separated from history, scoped navigation and exports.
4. Safe existing-schema application without reset/reseed. Source/contract
   generation, focused tests, relevant regressions and production builds.
5. Actual bilingual browser scenarios, workspace/scope reset and permission
   effects, mobile/keyboard checks; contextual actual screenshots and captioned
   short guided clips in the client docs.
6. Publish verified scoped changes to master before beginning the next feature.

Test central buyer origin independence, split seller funding, genuine versus
test capture, delivery versus dispatch, no-charge versus paid recovery,
accepted-but-unprovisioned applications, duplicate attempts, reapproval,
late/backdated facts, live owner deletion and exact export expiry. Do not mutate
money or payout status merely to generate an analytics milestone. Live provider
activation and deployment remain separate.
