# Research: Reports Module Implementation

## R1 — Scoping to two currently-real generators

**Decision**: Register only `InventoryLevelsReportGenerator` and
`CouponPerformanceReportGenerator`; the other 15 documented report types
stay unregistered.

**Evidence**: `documentation/modules/reports.md` lists 11 Tenant + 5 Admin +
1 Vendor report types. Cross-referencing this rollout's own tier history:
`Inventory` (049) and `Coupon` (042) are confirmed real, audited/implemented
modules with populated transactional tables; `Order` (050)/`Payment` (051)
are specced-but-not-implemented; `Shipping` (047) is real but has no actual
shipment data without real orders driving it.

**Rationale**: Directly mirrors Dashboard's (063) own resolution one spec
earlier in this tier — a fabricated or zero-valued snapshot for "revenue"
would violate the doc's own MVP acceptance criterion that "snapshot totals
reconcile with source tables," since there is no populated source table to
reconcile against yet.

**Alternatives considered**: Build placeholder generators returning empty
data for all 17 types — rejected; this would make the registry appear more
complete than it functionally is, and risks a caller mistaking an empty
placeholder snapshot for "verified zero activity" rather than "not
implemented yet."

## R2 — Registry pattern for incremental growth

**Decision**: `ReportGeneratorInterface` implementations are registered in
`ReportService`'s constructor/service-provider binding, keyed by string
`report_type`; adding report #3 (once its dependency is real) means adding
one new class and one registration line, not restructuring the service.

**Rationale**: Matches Dashboard's (063) own widget-registry shape exactly,
for consistency across this tier's two "graceful degradation for missing
dependencies" specs.

## R3 — Job resilience: one tenant's failure doesn't block others

**Decision**: `GenerateReportsSnapshotsJob` catches and logs (via
`report()`, per `055-base-module-audit`'s established convention) any
exception from an individual `(tenant, report_type)` generation attempt,
then continues to the next combination.

**Rationale**: A nightly batch job covering every tenant × every registered
report type has many independent units of work; one bad row/tenant should
never silently prevent every other tenant's legitimate report from
generating. This mirrors general batch-job resilience best practice and
this rollout's own repo-wide preference (established in 055) for logging
failures rather than swallowing or crashing.

## R4 — Read endpoint behavior for a missing "today" snapshot

**Decision**: A report read returns the most recent prior snapshot with its
own `period_start`/`period_end` explicitly stated in the response, rather
than fabricating a "live" number for a period whose job hasn't run yet.

**Rationale**: Consistent with the module's own "no live queries" design
principle — reports are pre-computed by design, so the correct behavior for
a not-yet-generated period is to show the last real snapshot with clear
period labeling, not to break the "never live-query" rule just to appear
current.

## R5 — Currency conversion out of scope for in-scope generators

**Decision**: Neither `InventoryLevelsReportGenerator` nor
`CouponPerformanceReportGenerator` needs currency conversion logic.

**Rationale**: Inventory counts and coupon redemption counts/discount
totals within a single tenant's own currency don't require the
snapshot-time cross-tenant conversion the doc describes for GMV-style
platform reports — that concern is scoped entirely to the deferred
revenue/GMV report types.
