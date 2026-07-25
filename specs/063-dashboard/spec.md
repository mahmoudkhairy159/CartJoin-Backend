# Dashboard Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 063
> **Module**: `Modules/Dashboard/`

## Overview

Dashboard provides role-specific, cached KPI widgets for Platform Admins,
Tenant Admins, and Vendor Admins — read-only visibility into revenue,
orders, stock, and support workload without direct SQL access.

## Problem / Current State

`Modules/Dashboard/` is a 100% scaffold — zero migrations exist at all (the
`Database/migrations` directory is empty), and the only wired capability is
a default Laravel resource-stub `User\DashboardController` attached to a
real `apiResource` route, despite the doc's own Actors table stating User
has **no** dashboard capability at all ("User | `auth:user-api` | None |
—"). This out-of-scope route/controller is removed rather than built,
matching the pattern already established for stray stubs in Commission
(057) and SettlementPayout (058). `vendor-api.php` is empty despite the doc
explicitly describing real Vendor Admin widgets (sales by tenant, open
orders, rejected products, inventory alerts, payout status) — this is a
genuine gap to build, unlike GiftCard's/Loyalty's/Wallet's *correctly*
empty vendor surfaces from Tier 8 (those modules explicitly exclude Vendor
Admin; this one explicitly includes them).

**Dependency reality.** The doc's own dependency list (`Order`, `Payment`,
`Inventory`, `Product`, `Vendor`, `SupportTicket`, `Reports`) is mostly
either specced-but-not-implemented (`Order` 050, `Payment` 051, per this
rollout's human-run `/speckit.implement` rule) or not yet reached in this
same tier's ordering (`Reports` is 064, later in Tier 9). Only `Inventory`,
`Product`, `Vendor`, and `SupportTicket` (its Tenant-visibility bug fixed in
`062-support-ticket-audit` this same session) are real, already-implemented
producers today.

## Outcome

`Modules/Dashboard` gains a `dashboard_widget_snapshots` table (new
migration — this module owns genuinely zero schema today), a widget-registry
Contract/Service pattern, and Controller wiring across Admin/Tenant/Vendor
surfaces (User surface removed). Per the doc's own two explicitly-listed
open decisions, this MVP resolves toward: only widgets backed by currently-real
data sources ship in this pass (low-stock/inventory alerts, product catalog
counts, vendor pending-approval counts via `tenant_vendors`, support ticket
workload); Order/Payment/Reports-dependent widgets (revenue, GMV, orders,
payout status) return the doc's own already-specified "explicit empty
state, never a silently-omitted key" rather than querying nonexistent data
or fabricating numbers — and `Reports` is not treated as a hard dependency
for v1; widgets query transactional tables directly with tight indexes, per
the doc's own second listed option.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant aggregates (currently-real subset only) | All tenants |
| Tenant Admin | `tenant-api` | Store KPIs (currently-real subset only) | Own tenant |
| Vendor Admin | `vendor-api` | Seller KPIs (currently-real subset only) | Own vendor + active (approved) tenant workspace |

User has no dashboard capability at all — confirmed correct per the doc's
own Actors table; the existing stray User route/controller is removed.

## User Stories

- As a **Tenant Admin**, I want a low-stock alert widget, so that I know when to reorder without querying Inventory directly.
- As a **Vendor Admin**, I want my pending-approval and rejected-product counts for my current tenant workspace, so that I know what needs my attention.
- As a **Platform Admin/Tenant Admin**, when a widget's underlying data source doesn't exist yet (revenue, GMV — Order/Payment not yet implemented), I want a clear "unavailable" state, not a silently missing key or a fabricated zero, so that the frontend contract stays stable and honest.

## Functional Requirements

### Widget Registry and Resolution

**REQ-063-001**: `DashboardServiceInterface::getWidget(string $guard, int $actorId, ?int $tenantId, ?int $vendorId, string $widgetKey, string $period): array` resolves a widget by key against a registry of currently-real widgets only (see Reference Widgets); an unknown or not-yet-supported widget key returns the doc's own specified explicit empty-state shape (`{available: false, reason: '...'}`), never a missing key or a fabricated value.
- Acceptance: Requesting a supported widget (e.g. `low_stock_count`) returns real data; requesting `revenue` (Order/Payment-dependent, not yet real) returns the explicit unavailable shape, not a 404, not a silent omission, not a zero.

### Reference Widgets (Currently-Real Data Sources Only)

**REQ-063-002**: The following widgets are built against already-real producers: Tenant/Vendor `low_stock_count` (Inventory), Tenant `product_catalog_count` (Product), Vendor `pending_approval_status` (`tenant_vendors.status`), Tenant `open_support_tickets_count` (SupportTicket, now correctly tenant-scoped per `062`). Revenue/GMV/order-count/payout-status widgets are explicitly not built in this pass (see Compliance Gaps / Out of Scope).
- Acceptance: Each listed widget's returned number is independently reproducible via a direct query against its source table for the same actor/tenant/period filter.

### Caching

**REQ-063-003**: Widget results are cached per `dashboard:{guard}:{actorId}:{tenantId}:{vendorId}:{widgetKey}:{period}` key with a 5-minute default TTL (per the doc's own stated default); a cache miss computes and stores, a cache hit skips the query entirely.
- Acceptance: A second request for the same widget/actor/tenant/period within 5 minutes does not re-run the underlying query (verifiable via a query-count assertion in tests).

### Dual Vendor Scoping

**REQ-063-004**: Every Vendor Admin widget request is dual-scoped by `vendor_id` (from the authenticated Vendor Admin) and the resolved, `tenant_vendors`-approved `tenant_id` (active workspace via `X-Tenant-Id`) — never a global vendor total across tenants.
- Acceptance: The same Vendor Admin's widget numbers differ (or are independently zero) across two different tenant workspaces; a request for a vendor/tenant pair that isn't `approved` returns 404, not 403.

## Compliance Gaps

> IMPLEMENT spec — module owns zero schema/business logic today; this section lists gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own Actors table stating User has no dashboard capability at all | Scope/doc mismatch | Low |
| `vendor-api.php` is empty despite the doc explicitly describing real Vendor Admin widgets — a genuine gap, not a correctly-scoped exclusion (contrast with GiftCard/Loyalty/Wallet in Tier 8) | Scope gap | Medium |
| Zero migrations exist for `DashboardWidgetSnapshot`, the module's own documented core entity | Missing schema | Medium |

## Success Criteria

- Every currently-real widget's number is independently reproducible from its source data.
- A not-yet-available widget always returns the same explicit, stable "unavailable" shape — never a missing key, never a fabricated number.
- A cached widget response is served without re-querying within its TTL.
- A Vendor Admin's widget data never crosses vendor or tenant boundaries.

## Tenant Isolation Rules

- Every Tenant Admin widget query is scoped to `tenant_id`, resolved from
  context, never the request body.
- Vendor Admin widget queries are dual-scoped (`vendor_id` + resolved
  `tenant_id` + `tenant_vendors.approved`), mirroring the pattern
  established throughout this rollout (`047`/`049`/`050`/`052`/`053`/`057`/
  `058`).
- Platform Admin's cross-tenant aggregate view is the sole exception,
  explicitly gated behind `permission:dashboard.platform-view` per the
  doc's own Key Workflow #3.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `DashboardWidgetSnapshot` | A pre-computed value for one widget/actor/tenant/period (used by future scheduled-refresh widgets; not required for this pass's directly-queried widgets) | Yes |

## Reference Modules

- `Commission` (`057-commission`) / `SettlementPayout` (`058-settlement-payout`) — the out-of-scope-stub-removal precedent this spec's User-surface removal follows.
- `Refund` (`052-refund`) / `Commission` (`057-commission`) — the lazy-degradation-for-unbuilt-producers pattern this spec's "explicit unavailable widget" resolution mirrors, adapted for a read-only reporting context instead of a write path.

## Documentation Sources

- `documentation/modules/dashboard.md`
- `.specify/memory/constitution.md`
- `specs/062-support-ticket-audit/spec.md` (confirms SupportTicket's tenant-scoping is now correct, making its widget trustworthy)

## Edge Cases

- A widget request for a guard/actor with genuinely zero data (e.g. a
  brand-new tenant with no low-stock items) — returns a real `0`, not the
  "unavailable" shape; "unavailable" is reserved for widgets whose
  *data source itself* doesn't exist yet, not for a legitimately empty
  result.
- A Vendor Admin querying a widget for a tenant workspace where their
  `tenant_vendors` link is `pending` (not yet `approved`) — 404, matching
  every other dual-scoped Vendor surface in this rollout.

## Assumptions

- Per Clarifications, `DashboardWidgetSnapshot` (the doc's own documented
  scheduled-refresh entity) is created via migration now for forward
  compatibility, but no scheduled job populates it in this pass — all
  widgets in REQ-063-002 query transactional tables directly, since none of
  them are expensive enough to require precomputation yet (unlike the
  Order/Payment-dependent widgets, which aren't built at all in this pass).
- `DashboardLayout` (the doc's own explicitly-marked "optional, P3") is out
  of scope entirely.

## Dependencies

- **Requires**: `Inventory` (already real), `Product` (already real), `Vendor` (already real), `SupportTicket` (already real, tenant-scoping fixed in `062`).
- **Enables**: Once `Order`/`Payment`/`Reports` are implemented by a human running `/speckit.implement` on their own specs, the revenue/GMV/payout widgets this spec explicitly defers can be added as new registry entries without restructuring the widget-resolution mechanism this spec builds.

## Out of Scope

- Revenue, GMV, order-count, and payout-status widgets — their data sources (`Order`, `Payment`) are specced but not implemented in this rollout; building them now would mean querying tables that don't exist.
- `Reports`-snapshot-backed widgets — `Reports` (064) hasn't been specced yet in this same tier; per Clarifications, this MVP doesn't treat it as a hard dependency at all.
- `DashboardLayout` (per-actor widget customization) — the doc's own explicitly-marked P3 item.
- Scheduled snapshot-refresh jobs — `DashboardWidgetSnapshot`'s table is created for forward compatibility, but no job populates it yet (see Assumptions).

## Clarifications

### Session 2026-07-10

- Q: Given the doc's own open decision ("which widgets ship in MVP vs. behind a feature flag?") and that most of Dashboard's documented dependencies (Order, Payment, Reports) don't exist as real code yet in this rollout, should this spec (A) build placeholder/mock widgets for the unavailable data sources so the full documented widget set "exists," or (B) build only the widgets backed by currently-real producers and have everything else return the doc's own already-specified explicit "unavailable" shape? → A: (B) Build only real widgets; a mock/placeholder widget would violate the doc's own rule that widget numbers must reconcile with their source module's real totals — a fake number is worse than an honest "not available yet" state, and the registry pattern this spec builds already accommodates adding the deferred widgets later without rework.
