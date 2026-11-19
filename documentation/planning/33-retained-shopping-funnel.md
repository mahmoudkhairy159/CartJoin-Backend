# Retained shopping funnel

Development checkpoint, 19 November 2026: optional measurement, authentic commerce
producers and durable scoped reports are implemented and tested locally. The
Storefront and Admin/Tenant/Vendor production previews passed English/Arabic
browser checks, private downloads and responsive layout checks. Contextual
English/Arabic guides include actual screenshots and captioned screenshot tours.
This is not live measurement activation or deployment.

## Product outcome

Help a merchant locate loss between a reported product view, a real cart addition,
checkout submission, committed purchase and qualifying funding. Count recorded
journeys, not verified humans, central customers, marketing attribution or revenue.
Keep Storefront tenant-private; the separate CartJoin platform is outside this
measurement surface. No historical browsing or abandonment is reconstructed.

## Measurement boundary

Collection is optional and off by default. Tenant availability and a separate
versioned, tenant-specific browser choice are required. Offers, cart-recovery,
purchase-feedback consent and the old global browser preference are not measurement
permission. Customers can withdraw; the capability is revoked and new collection
stops. No retrospective capture after consent. Existing essential shopping and
recommendation behavior do not depend on this optional feature.

The server issues an opaque, expiring, tenant-bound measurement capability. Only
its digest is retained. It is not login, cart or checkout authorization. Request
bodies cannot choose tenant, vendor, customer, event time or paid status. Wrong-store,
expired or revoked capability use cannot create measured stages or reveal another
store. Cart and checkout continue if optional measurement is unavailable.

Do not retain IP addresses, user agents, contact details, full URLs or fingerprinting
data for this feature. A client-generated UUID or the existing `X-Session-Id` is not
trusted correlation. Account changes cannot transfer a journey to another buyer;
guest continuity requires the existing verified guest capability and actual owner
operation rather than contact matching.

Retained journey/event data expires after 180 days through bounded maintenance.
Reports expose retained coverage limits rather than substituting zero for periods
before rollout or after source expiry. Withdrawal stops future optional collection;
it cannot rewrite a snapshot's historical observation cutoff. Do not retain new
raw optional stage facts for browsers that have not admitted measurement.
Retain policy-version supersession, withdrawal and principal-context end timestamps.
Each journey exposes its earliest collection end. Funding derived from essential
transaction data must also have been observed before that end; otherwise reporting
would silently continue optional measurement after withdrawal. A later end event
cannot retroactively remove facts from an earlier observation cutoff.

## Five distinct stages

| Stage | Required new observation |
| --- | --- |
| Product viewed | Browser reports a displayed product after successful rendering; server rechecks current tenant eligibility. This remains a reported observation, not verified human attention. |
| Item added | A successful server cart operation increases actual quantity. Failed, clamped no-op, removal, recalculate, quote and tender changes do not qualify. |
| Checkout submitted | A real validated checkout request reaches the owning checkout service; it does not imply purchase commitment or payment. |
| Purchase placed | One committed umbrella invoice is linked before cart clearing, inside placement's transaction. Split child orders do not multiply it. |
| Purchase funded | Retained Payment-owned funding evidence qualifies the placed purchase at the observation cutoff. Unpaid COD is not funded; later refund does not erase historical funding. |

Payment initialization can fail after placement commits. The placed stage must
survive that response without pretending funding succeeded. Idempotency replay
cannot manufacture additional stages. View, cart and vendor ownership are frozen
at their actual observation; current mutable catalog ownership cannot rewrite them.
The vendor projection requires that vendor's own qualifying stage chain and settled
child, never another seller's line or store-wide viewing denominator.

## Journey and report semantics

The fixed journey conversion horizon is 24 hours from server admission. Stages use server observation
times and immutable sequence/receipts. Later stages cannot fill missing earlier
ones. Raw observed stage volumes and missing-prior/linkage coverage are separate
from the ordered funnel. Missing or unfinished evidence is not called abandonment.

Report `from` and `to` select UTC server-admission calendar days, bounded to 93 days.
The default selects 30 mature entry days, ending two UTC days ago, so each admitted
journey has had its full 24-hour horizon by the cutoff. Yesterday remains selectable
with provisional results; `to` cannot exceed yesterday UTC.
Admission counts and journeys with any retained observation are distinct from the
five-stage funnel. A capability without a view does not count as a product view.
The observation cutoff is exclusive 00:00 UTC at the start of the request's UTC
day. Queued work retains that cutoff. Rates require an observed denominator and
a completed conversion horizon; unfinished populations are provisional, not final
conversion rates. Rates from view use the ordered product-view count, not admissions
or estimated visitors. Rates from the preceding stage use that ordered stage's
count. Zero-denominator rates are unavailable, not zero percent. Browser-only facts
without trusted purchase/test provenance remain explicitly unclassified; a failed
test payment attempt alone cannot taint a later genuinely funded purchase.
Withdrawal or another early collection end is a coverage limitation, not observed
abandonment. Expose its count and suppress final rates for the incomplete population.

Reports are versioned queued snapshots; GET never performs the heavy aggregate.
Generation must have durable bounded work, dispatch-loss recovery, lease fencing,
monotonic publication and reloadable status. Export remains private to its requesting
staff actor with expiry and current permission/workspace rechecks. Existing cohort
snapshots and financial reports retain their own definitions.

## Implementation ownership and release gates

Storefront owns measurement admission, capabilities and retained journey facts.
Cart and Invoice own authentic mutation/submission/placement producer seams.
Payment remains the funding authority. Reports consumes bounded read contracts,
owns generation/export and never writes commerce state. All new persistence uses
tenant context, reversible module migrations, one-based tinyInteger closed sets
and explicit repository scope predicates.

Acceptance covers disabled/withdrawn/version-changed collection, cross-tenant and
capability abuse, bounded duplicate/conflicting events, rollback, delayed workers,
guest/account switching, split invoices, unpaid/canceled seller children, sticky
test exclusion, UTC boundaries and immature windows. Essential commerce regressions,
all three staff dashboards, the isolated Storefront, English/Arabic browser evidence
and contextual guide media are required before publication. No live provider or
deployment activation is included.
