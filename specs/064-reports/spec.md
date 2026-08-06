# Reports Module — Implementation

> Status: Revised 2026-08-06 against the live repository
> Feature: 064
> Module: `Modules/Reports`

## Problem and outcome

Tenant and platform operators need period-based commerce reporting without
running heavy aggregates during an API request. Reports must read finalized
transactional data, write no business records, preserve tenant isolation, and
return a stable unavailable response when a documented report has no reliable
source in the current codebase.

## Actors and scope

| Actor | Guard | Scope |
|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant snapshots and exports |
| Tenant Admin | `tenant-api` | The resolved tenant only |
| Vendor Admin | `vendor-api` | Own vendor and approved `X-Tenant-ID` workspace; vendor view is limited to data that can be derived through `products.vendor_id` |

There is no User Reports surface.

## User stories and acceptance scenarios

### US1 — Read trustworthy period reports

As an operator, I want a report for a known period so that I can make
decisions from finalized data.

- Given a registered report and a matching snapshot, when I request it, then
  the response includes the snapshot period, generation time, and data.
- Given no matching snapshot, when I request it, then the response is a stable
  unavailable result and does not run a live aggregate query.
- Given a report type that is documented but not currently backed by a
  reliable source, when I request it, then the same unavailable result is
  returned rather than fabricated totals.

### US2 — Generate snapshots

As the platform, I want scheduled snapshots so that report reads remain fast
and deterministic.

- For each tenant and registered report type, generation creates or replaces
  one snapshot for the requested granularity and date range.
- Tenant generators only read rows whose `tenant_id` equals the resolved
  tenant; platform generation may aggregate across tenants.
- A failure for one tenant or report type is logged and does not stop the
  remaining generation attempts.

### US3 — Export reports

As an operator, I want to export a report asynchronously so that large files
do not block an API request.

- Export requests return a trackable job identifier.
- Export work uses the `exports` queue and produces a downloadable file that
  expires 24 hours after creation.
- Export status never exposes a file belonging to another tenant, vendor, or
  unauthorized actor.

### US4 — Enforce scope

As a tenant or vendor operator, I must never see another workspace’s report.

- Tenant reads and exports derive `tenant_id` from authenticated context; a
  request body or query parameter cannot override it.
- Vendor reads and exports require the authenticated vendor, a valid
  `X-Tenant-ID`, and an approved `tenant_vendors` relationship.
- Wrong-tenant or unapproved-workspace requests return 404, not 403.

## Functional requirements

- **FR-064-001**: The module shall model and persist snapshots in the existing
  `commerce_report_snapshots` table without adding raw reporting tables.
- **FR-064-002**: The service shall resolve report keys through a generator
  registry and expose a catchable unavailable condition for unregistered keys.
- **FR-064-003**: Registered generators shall cover the currently trustworthy
  sources: revenue, orders, inventory, coupons, payments, shipping, products,
  and users. Revenue and payment totals shall use finalized payment/order
  states and decimal-safe values.
- **FR-064-004**: Each generator shall accept an optional tenant scope and a
  date range, and its output shall be reproducible from the source tables for
  the same inputs.
- **FR-064-005**: The daily generation job shall attempt every tenant/type
  independently; the weekly cleanup job shall remove snapshots older than 90
  days.
- **FR-064-006**: Admin, tenant, and vendor read/export/status endpoints shall
  return the project response envelope and stable unavailable responses.
- **FR-064-007**: Tenant and vendor repositories shall centralize scope
  predicates; vendor queries shall join through `products.vendor_id` and verify
  approved tenant membership.
- **FR-064-008**: ACL configuration shall provide `reports.show` and
  `reports.export` for every exposed guard.

## Current source boundary

The following documented report types remain unavailable until their source
data is reliable or their required attribution is modeled: top categories,
flash-sale comparison, cross-tenant vendor consolidation, and moderation
queue. They must not receive placeholder generators or fabricated zero values.

## Edge cases

- Empty periods still produce zero-valued registered snapshots.
- A future period or a period without a snapshot returns unavailable, not the
  latest unrelated period.
- A nullable `tenant_id` is used only for platform snapshots; tenant/vendor
  reads never match null tenant IDs.
- Re-running the same tenant/type/period is idempotent.

## Success criteria

- 100% of registered report reads are served from snapshots, not request-time
  aggregate queries.
- Direct source-table reconciliation matches every registered generator for
  the same tenant and period.
- A failed generation attempt does not prevent any unrelated tenant/type from
  being attempted.
- Cross-tenant and unapproved vendor-workspace access returns 404 and exposes
  no foreign report data.
- Export files are unavailable after 24 hours and cannot be downloaded by an
  unauthorized actor.

## Dependencies and assumptions

- Existing Order, Payment, Inventory, Shipping, Product, User, and Coupon
  tables are the source of truth; no composer or migration change is required.
- Existing route prefixes, JWT guards, ACL middleware, ApiResponseTrait, and
  named `exports` queue are reused.
- Existing snapshot rows are treated as replaceable period projections; the
  module does not mutate orders, payments, inventory, coupons, or shipments.
