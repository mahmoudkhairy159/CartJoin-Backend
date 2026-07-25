# Research: Dashboard Module Implementation

## R1 — Confirming zero migrations exist

**Decision**: A new `dashboard_widget_snapshots` migration is required —
this is a genuine schema gap, not a doc-drift finding.

**Evidence**: `find Modules/Dashboard -type d` shows an empty
`Database/migrations` directory. No other module in this rollout so far has
had literally zero schema at all (even the barest scaffolds — Refund 052,
SettlementPayout 058 — had real migrations already).

## R2 — Removing the User surface

**Decision**: Remove `User\DashboardController` and empty `user-api.php`.

**Evidence**: `documentation/modules/dashboard.md`'s own Actors table:
"User | `auth:user-api` | None | —". The existing `user-api.php` wires a
real `apiResource` route to a default Laravel resource stub — contradicting
the doc's own explicit statement.

**Rationale**: Mirrors the established pattern (Commission 057,
SettlementPayout 058) of removing rather than building out a controller the
module's own doc says shouldn't exist.

## R3 — Building the Vendor surface

**Decision**: Build real Vendor Admin widgets — this is a genuine gap, not
a correctly-scoped exclusion.

**Rationale**: Contrast with Tier 8's GiftCard/Loyalty/Wallet, where an
empty `vendor-api.php` matched each doc's own explicit statement that
Vendor Admin has no capability. Here, the doc explicitly describes real
Vendor Admin widgets (sales by tenant, open orders, rejected products,
inventory alerts, payout status) — the empty route file contradicts the
doc, making this a build task, not a confirmation of correct scope.

## R4 — Scoping to currently-real widgets only

**Decision**: Build exactly four widgets (low-stock count, product catalog
count, vendor pending-approval status, open support tickets count);
everything else returns the doc's own specified explicit "unavailable"
shape.

**Rationale**: Per Clarifications — mocking a revenue/GMV widget with fake
or zero data would violate the doc's own MVP acceptance criterion ("numbers
reconcile with the Order module's paid totals for the same period") in the
worst possible way: producing a number that looks real but reconciles with
nothing, since Order/Payment don't exist as real code yet. An honest
"unavailable" state is strictly better and matches the doc's own explicit
rule: "A widget that has no data for the actor/tenant returns an explicit
empty state, never a silently-omitted key."

**Alternatives considered**: Build all documented widgets now, querying
Order/Payment's migrated-but-business-logic-free tables directly — rejected;
Order/Payment (050/051) are specced but their tables/business logic aren't
implemented yet (per this rollout's human-run `/speckit.implement` rule),
so there is nothing real to query. Building against tables that exist only
as bare migrations (no populated data, no confirmed correct schema
semantics from a shipped service layer) would produce meaningless numbers.

## R5 — Reports as a non-hard dependency

**Decision**: Widgets query transactional tables directly; `Reports` (064,
not yet specced) is not a dependency of this spec at all.

**Rationale**: Directly adopts the doc's own second listed option for its
own open decision #2 ("Is `Reports` a hard dependency for v1, or can early
widgets query transactional tables directly with tight indexes?").
Additionally, `Reports` hasn't been specced yet in this rollout (it's next,
064) — waiting for it would block Dashboard on a dependency this rollout's
own tier ordering places after it.

## R6 — Direct cross-module reads as a scoped exception, not a Principle II violation

**Decision**: `DashboardService`'s four in-scope widgets query
Inventory/Product/Vendor/SupportTicket's tables directly (via each module's
own Eloquent models, read-only), rather than each module exposing a new
"dashboard aggregate" service method.

**Rationale**: This rollout's Module-First Architecture violations found in
Tax (054)/Currency (056)/Pricing's various stage audits were about a
consumer bypassing a producer's *own encapsulated business logic* (rate
resolution, currency lookup) that the producer's service layer already
implements. Here, there is no equivalent producer-side logic to bypass —
"count of low-stock items" is a plain read query, not a business rule
owned by Inventory's service layer. Building four single-purpose "give me
a dashboard number" methods across four modules, for one reporting
consumer, would be premature abstraction the doc's own Rules section
explicitly anticipates avoiding ("query transactional tables directly with
tight indexes").
