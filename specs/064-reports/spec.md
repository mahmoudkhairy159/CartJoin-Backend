# Reports Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 064
> **Module**: `Modules/Reports/`

## Overview

Reports provides pre-computed commerce analytics for Tenant Admins (store
performance) and Platform Admins (cross-tenant aggregates), reading from
finalized transactional tables via nightly snapshot generation —
never live-queried at request time, and never writing to business records.

## Problem / Current State

`Modules/Reports/` is a near-total scaffold. One real migration exists —
`commerce_report_snapshots` (tenant-scoped, nullable for platform-wide,
`report_type`/`period_granularity`/`period_start`/`period_end`/`data` json)
— but there are zero controllers of any kind (`Http/Controllers` is
completely empty, not even stubs), zero ACL configs, and zero
Contracts/Services/Repositories.

**Dependency reality — the largest gap of its kind in this rollout.** The
doc lists 11 Tenant Admin reports, 5 Platform Admin reports, and a Vendor
performance report. Almost all of them depend on `Order`/`Payment`
transactional data that doesn't exist as real code yet (`Order` 050,
`Payment` 051 are specced but not implemented, per this rollout's
human-run `/speckit.implement` rule) — or, for modules that are themselves
real (`Shipping`, audited and mature in `047`), have no actual transactional
data flowing through them yet, since nothing drives a real shipment without
a real order behind it. Only two of the doc's listed reports are backed by
genuinely real, populated data today: **Inventory levels** (`Inventory`,
audited and mature in `049`) and **Coupon performance** (`Coupon`,
implemented in `042`).

## Outcome

`Modules/Reports` gains the full snapshot-generation architecture — a
`ReportGeneratorInterface` registry pattern, the daily
`GenerateReportsSnapshotsJob`, and the read/export endpoint pattern across
Admin/Tenant/Vendor surfaces — but wires real generators only for
**Inventory levels** and **Coupon performance**. Every other listed report
type is registered by name in the generator registry but produces no
snapshot until its underlying module (`Order`, `Payment`, etc.) becomes
real; requesting an unregistered-generator report type returns the same
explicit "not yet available" shape this rollout already established for
Dashboard (063), rather than querying nonexistent transactional data.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant aggregates (currently-real subset only) | All tenants |
| Tenant Admin | `tenant-api` | Store reports + exports (currently-real subset only) | Own tenant |
| Vendor Admin | `vendor-api` | Own sales/performance reports per workspace (currently-real subset only) | Own vendor + active (approved) tenant workspace |

User has no Reports capability at all — confirmed correct per the doc
(no User row in its Actors table, matching the empty `user-api.php`).

## User Stories

- As a **Tenant Admin**, I want an inventory-levels report I can trust and export, so that I can plan reordering without querying the database directly.
- As a **Tenant Admin**, I want a coupon-performance report showing redemption counts and discount totals, so that I can evaluate a promotion's actual impact.
- As a **Tenant Admin**, when I request a report whose underlying data doesn't exist yet (revenue, orders), I want a clear "not available" response, not a confusing error or fabricated numbers, so that I know to check back later rather than assume the platform is broken.

## Functional Requirements

### Snapshot Generation Architecture

**REQ-064-001**: `ReportServiceInterface::generateSnapshot(string $reportType, ?int $tenantId, string $periodGranularity, string $periodStart, string $periodEnd): CommerceReportSnapshot` resolves a registered `ReportGeneratorInterface` implementation for `$reportType` and writes one `commerce_report_snapshots` row containing its computed `data` payload; requesting generation for an unregistered report type throws a specific, catchable exception (used by the daily job to skip gracefully, not crash the whole run).
- Acceptance: Generating a snapshot for `inventory_levels` or `coupon_performance` produces a real, reproducible `data` payload; generating one for `revenue` (unregistered) is skipped without halting the job for the other, real report types.

### Reference Generators (Currently-Real Data Sources Only)

**REQ-064-002**: Two `ReportGeneratorInterface` implementations are registered: `InventoryLevelsReportGenerator` (on-hand/reserved/low-stock/out-of-stock counts, per tenant, from `Inventory`'s real tables) and `CouponPerformanceReportGenerator` (redemption count, total discount, revenue-with-coupon, per tenant, from `Coupon`'s real tables).
- Acceptance: Each generator's snapshot `data` payload is independently reproducible via a direct query against its source module's tables for the same tenant/period.

### Scheduled Snapshot Job

**REQ-064-003**: `GenerateReportsSnapshotsJob` (scheduled daily) iterates every tenant and every *registered* report type, generating one snapshot per `(tenant, report_type, period)`; unregistered report types are skipped, logged, but never cause the job to fail for other tenants/report types.
- Acceptance: A single tenant's failed snapshot generation (e.g. a transient DB error) doesn't prevent other tenants' snapshots from generating in the same run.

### Read and Export Endpoints

**REQ-064-004**: Each currently-real report type has a read endpoint (`GET /reports/{type}?period=...`) returning its latest matching snapshot (or the explicit "not yet available" shape for an unregistered type) and a queued export endpoint (`POST /reports/export/{type}` → `{job_id}`, `GET /reports/exports/{jobId}` → `{status, download_url}`), per the doc's own documented export flow.
- Acceptance: Requesting `inventory-levels` returns the latest snapshot; requesting `revenue` returns the stable "not yet available" shape, never a 404 or a fabricated value; an export job runs on the `exports` queue (matching this codebase's established named-queue convention) and its download link expires after 24 hours, per the doc's own rule.

### Vendor Dual Scoping

**REQ-064-005**: A Vendor Admin's report requests are dual-scoped by `vendor_id` (from the authenticated Vendor Admin) and the resolved, `tenant_vendors`-approved `tenant_id` — never a cross-tenant vendor aggregate (explicitly Phase 2 per the doc's own "Marketplace scenarios" note).
- Acceptance: A request for a vendor/tenant pair that isn't `approved` returns 404, not 403.

## Compliance Gaps

> IMPLEMENT spec — module owns almost no business logic today; this section lists gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Zero controllers, ACL, or business logic exist despite one real, already-migrated core table | Missing implementation | Medium |
| Doc lists 17 report types, only 2 of which have any real underlying data today | Dependency-reality gap | Medium — resolved via generator-registry scoping |

## Success Criteria

- Every currently-real report's snapshot data is independently reproducible from its source module.
- A not-yet-available report type always returns the same explicit, stable "unavailable" shape.
- A single tenant's or report type's snapshot-generation failure never blocks other tenants'/types' snapshots in the same scheduled run.
- A Vendor Admin's report data never crosses vendor or tenant boundaries.

## Tenant Isolation Rules

- `commerce_report_snapshots.tenant_id` is nullable specifically for
  platform-wide (cross-tenant) snapshots, per the doc's own schema note —
  every Tenant/Vendor-guard read is scoped to a real, resolved `tenant_id`,
  never `NULL`, never the request body.
- Vendor-guard reads are dual-scoped (`vendor_id` + resolved `tenant_id` +
  `tenant_vendors.approved`), mirroring the pattern established throughout
  this rollout, most recently in Dashboard (`063`).

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `CommerceReportSnapshot` | A pre-computed report payload for one report type/tenant/period | Yes (nullable for platform-wide) |

## Reference Modules

- `Dashboard` (`063-dashboard`) — the "only build currently-real widgets/reports, explicit unavailable shape for everything else" resolution philosophy this spec applies at a larger scale (17 documented report types vs. Dashboard's smaller widget set).
- `Inventory` (`049-inventory-audit`) / `Coupon` (`042-coupon`) — the two real, already-populated data sources this spec's two generators query.

## Documentation Sources

- `documentation/modules/reports.md`
- `.specify/memory/constitution.md`
- `specs/063-dashboard/spec.md` (the sibling "explicit unavailable state" resolution pattern this spec reuses)

## Edge Cases

- A tenant with zero inventory or zero coupon activity in a period — the
  generator still produces a real snapshot with zero-valued fields, not a
  skipped/missing snapshot (keeps the audit trail continuous, mirroring
  Commission's (057) same "still produce a Settlement even with zero
  contributing rows" reasoning).
- A report request for a period with no generated snapshot yet (e.g.
  today's daily job hasn't run) — returns the most recent prior snapshot
  with its own `period_start`/`period_end` clearly stated, never a
  fabricated "current" number.

## Assumptions

- The `GenerateReportsSnapshotsJob`'s daily schedule (01:00, per the doc)
  applies uniformly to both registered generators; per-report-type
  scheduling granularity (the doc's own open question about "real-time-ish
  hourly tiers") is deferred.
- `CleanOldReportSnapshotsJob` (weekly, deletes snapshots older than 90
  days, per the doc) is built alongside the generation job since both are
  explicitly documented scheduled jobs with no dependency on Order/Payment.
- Currency conversion for platform-wide GMV-style snapshots (per the doc's
  own "Marketplace scenarios" note about snapshot-time rates) doesn't apply
  to either of this spec's two in-scope generators (neither involves
  cross-currency GMV) — deferred alongside the revenue/GMV reports
  themselves.

## Dependencies

- **Requires**: `Inventory` (already real), `Coupon` (already real).
- **Enables**: Once `Order`/`Payment`/`Shipping`-with-real-order-data are implemented by a human running `/speckit.implement`, the remaining 15 report types this spec explicitly defers can be added as new `ReportGeneratorInterface` registrations without restructuring the snapshot architecture this spec builds.

## Out of Scope

- Revenue, order-analytics, top-products, top-categories, user-analytics, payment-summary, shipping-summary, flash-sale-results, vendor-performance, and all 5 Platform Admin report types — their data sources (`Order`, `Payment`) don't exist as real, populated code yet in this rollout.
- Real-time/hourly report tiers (doc's own open decision) — not resolved here; nightly-only for the two in-scope generators.
- Cross-tenant vendor-consolidated reports — explicitly Phase 2 per the doc's own "Marketplace scenarios" note.
- Currency conversion / snapshot-time-rate handling — not applicable to either in-scope generator; deferred alongside the revenue/GMV reports themselves.

## Clarifications

### Session 2026-07-10

- Q: Given that 15 of the doc's 17 listed report types depend on data sources (`Order`, `Payment`) that don't exist as real code in this rollout, should this spec (A) build placeholder generators for all 17 so the full documented report catalog "exists" in the registry, or (B) build the full snapshot architecture but register real generators only for the two currently-real data sources (Inventory, Coupon), leaving the rest unregistered until their dependencies become real? → A: (B) Real generators only for currently-real sources; a placeholder generator producing fabricated or zero data for e.g. "revenue" would violate the doc's own MVP acceptance criterion that "snapshot totals reconcile with source tables" — there is no source table with real data to reconcile against yet. This directly mirrors the resolution already established for Dashboard (`063`) one spec earlier in this same tier.
