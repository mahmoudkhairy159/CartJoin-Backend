# MarketplaceOperations Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 068
> **Module**: `Modules/MarketplaceOperations/`

## Overview

MarketplaceOperations coordinates the operational muscle a multi-vendor
marketplace needs beyond CRUD: product moderation queues with SLA tracking,
a dispute ledger tied to `SupportTicket`, and cross-tenant trust-and-safety
tooling — orchestrating existing modules rather than duplicating their
data.

## Problem / Current State

`Modules/MarketplaceOperations/` is a 100% scaffold: zero migrations, zero
Contracts/Services/Repositories, and only a default Laravel resource-stub
User `apiResource` route, despite the doc's own "Guards" header listing
only `admin-api`/`tenant-api`/`vendor-api` — no `user-api` at all (a User
raises a dispute via `SupportTicket`'s own existing surface, not a
MarketplaceOperations User surface). This stray route/stub is removed,
matching the pattern already established this session for Dashboard,
AuditLog, and ImportExport.

**Dependency reality — better than most Tier 9 modules.** This module
orchestrates `Product`, `Order`, `Vendor`, `Commission`, `SettlementPayout`,
and `SupportTicket` — it owns no catalog/order/vendor tables itself, only
`ModerationQueueItem`, `MarketplaceDispute`, `SlaBreachLog`. Unlike
Dashboard (063) or Reports (064), most of this module's MVP can actually be
built for real: `Product`, `Vendor`, and `SupportTicket` (its
tenant-scoping bug fixed in `062-support-ticket-audit` this same session)
are all real, already-implemented modules. Only the "dispute resolution
triggers a refund" sub-workflow depends on `Refund` (052, specced this
rollout but not yet implemented per the human-run `/speckit.implement`
rule) and must be consumed lazily.

**Doc's own open decisions, resolved by existing schema and dependency
reality.** Open decision #1 ("is moderation mandatory or configurable per
tenant?") is already answered by existing, real schema:
`tenant_settings.vendor_product_auto_publish` exists today (default `0` —
moderation required by default), confirmed via its own migration. This spec
uses it directly; no new column is needed. Open decision #2 ("does dispute
resolution write refunds directly, or only recommend + require a second
approval?") resolves naturally given Refund isn't real yet: this spec
records the resolution intent/recommendation immediately, and actually
calls `RefundServiceInterface` lazily (the established
`FeatureUnavailableException` pattern) once Refund exists — "write directly"
simply isn't possible today, which doubles as the answer.

## Outcome

`Modules/MarketplaceOperations` gains `ModerationQueueItem`/
`MarketplaceDispute`/`SlaBreachLog` models with a full Contract/Service/
Repository stack across Admin/Tenant/Vendor surfaces; a product-moderation
approve/reject/escalate state machine respecting
`tenant_settings.vendor_product_auto_publish`; a scheduled SLA-breach job;
dispute-resolution recording with lazy Refund triggering; cross-tenant bulk
vendor suspension (reusing `tenant_vendors`); and optimistic locking against
the double-resolution race the doc's own Risks section flags.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant queues, dispute resolution, bulk vendor actions, SLA breach review | All tenants |
| Tenant Admin | `tenant-api` | Own moderation queue (approve/reject/escalate), own disputes, SLA config | Own tenant |
| Vendor Admin | `vendor-api` | View own submissions' moderation status; view (not resolve) disputes they are party to | Own vendor + active (approved) tenant workspace |

User has no MarketplaceOperations-specific surface — disputes are raised
via `SupportTicket`'s own existing endpoints and mirrored here internally.

## User Stories

- As a **Tenant Admin**, I want a queue of pending vendor product submissions with an SLA timer, so that nothing sits unreviewed.
- As a **Vendor Admin**, I want to see exactly why my product was rejected, so that I can fix and resubmit.
- As a **Platform Admin**, I want to suspend an abusive vendor across all tenants in one action, so that fraud response is fast.
- As a **Tenant Admin**, I want a dispute's refund recommendation recorded immediately even though the actual refund can't execute yet, so that the decision itself isn't blocked on a dependency still being built.

## Functional Requirements

### Product Moderation Queue

**REQ-068-001**: A vendor product submission creates a `ModerationQueueItem` (`pending`) **only if** the tenant's `tenant_settings.vendor_product_auto_publish` is falsy; if truthy, the product publishes immediately with no queue item at all. A Tenant Admin can `approve` (publishes the product) or `reject` (requires a reason code, notifies the vendor) a pending item; a rejected item can be resubmitted, re-entering the queue with a fresh SLA.
- Acceptance: A tenant with `vendor_product_auto_publish = true` never generates a queue item for a new submission; a tenant with it `false` always does; a resubmission after rejection gets a new SLA timer, not the expired original.

### SLA Breach Tracking

**REQ-068-002**: `CheckModerationSlaJob` (scheduled) flags any `pending` `ModerationQueueItem` past its `sla_due_at` (computed from `tenant_settings.moderation_sla_hours`, falling back to a platform-wide default), writes a `SlaBreachLog`, and transitions the item to `escalated`.
- Acceptance: An item past its SLA is flagged exactly once per breach (not duplicated on repeated job runs); an item resolved before its SLA is never flagged.

### Dispute Recording and Resolution

**REQ-068-003**: A dispute raised via `SupportTicket` is mirrored into a `MarketplaceDispute` row (linked to the originating ticket); a Tenant/Platform Admin can resolve it with a `resolution_type` (`refund`/`replacement`/`dismissed`) and a note. A `refund` resolution resolves `Modules\Refund\App\Contracts\RefundServiceInterface` lazily via the container, wrapping resolution failure in `FeatureUnavailableException` — the dispute's resolution is recorded regardless of whether the actual refund can execute yet.
- Acceptance: Resolving a dispute as `refund` always records the resolution and note immediately; if `Refund` isn't bound, the actual refund call surfaces `FeatureUnavailableException` cleanly without losing the recorded resolution.

### Double-Resolution Race Protection

**REQ-068-004**: `ModerationQueueItem.status` and `MarketplaceDispute.status` transitions use optimistic locking (a version/updated-at check) — two concurrent resolution attempts on the same item never both succeed.
- Acceptance: Two simultaneous approve/reject (or dispute-resolve) requests against the same item result in exactly one success and one conflict response, never both silently applying.

### Bulk Vendor Suspension

**REQ-068-005**: A Platform Admin can bulk-suspend a vendor across every tenant it's linked to in one action — each affected `tenant_vendors` row transitions to `suspended`, respecting that tenant's own approval state (a `tenant_vendors` row not yet `approved` isn't affected the same way as an `approved` one), with an audit trail of every affected row.
- Acceptance: Suspending a vendor present in 3 tenants transitions all 3 `tenant_vendors` rows; the response lists exactly which rows were affected.

### Vendor Dual-Scoped Visibility

**REQ-068-006**: A Vendor Admin can view (never resolve) their own submissions' moderation status and disputes they are party to, scoped by `vendor_id` + resolved, `tenant_vendors`-approved `tenant_id`.
- Acceptance: A Vendor Admin's request for another vendor's moderation item or dispute returns 404, not 403.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Guards" header never listing `user-api` at all | Scope/doc mismatch | Low |
| No `ModerationStatus`/`DisputeStatus`/`DisputeResolutionType` backed enums exist despite the doc defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- A tenant's auto-publish setting is always respected — no queue item when publishing is automatic, always one when it isn't.
- No SLA breach is ever flagged twice for the same item, nor missed for an item genuinely overdue.
- A dispute's resolution is always recorded immediately, regardless of whether its downstream action (refund) can execute yet.
- No two concurrent resolution attempts on the same item can both succeed.
- A vendor bulk-suspension affects every one of that vendor's tenant links in one action, with a full audit trail.

## Tenant Isolation Rules

- `moderation_queue_items`, `marketplace_disputes`, `sla_breach_logs` are
  all tenant-scoped via `tenant_id`, always resolved from context, never
  the request body.
- Vendor-guard visibility is dual-scoped (`vendor_id` + resolved `tenant_id`
  + `tenant_vendors.approved`), mirroring the pattern established
  throughout this rollout.
- Platform Admin bulk vendor actions explicitly cross tenant boundaries by
  design (per the doc's own workflow #4), gated behind an explicit
  permission, not an oversight.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ModerationQueueItem` | A pending/resolved review of a vendor product submission | Yes |
| `MarketplaceDispute` | A user-vendor dispute mirrored from a SupportTicket | Yes |
| `SlaBreachLog` | A record of a moderation queue item missing its SLA | Yes |

## Reference Modules

- `Commission` (`057-commission`) / `SettlementPayout` (`058-settlement-payout`) — the lazy-consumption pattern (`FeatureUnavailableException`) this spec's refund-triggering dispute resolution reuses.
- `SupportTicket` (`062-support-ticket-audit`) — the real, now-correctly-tenant-scoped module this spec mirrors disputes from.
- `Vendor` (already real) — `tenant_vendors`, the table this spec's bulk-suspension workflow reuses directly.

## Documentation Sources

- `documentation/modules/marketplace-operations.md`
- `.specify/memory/constitution.md`
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php` (confirms the real `vendor_product_auto_publish` column)
- `specs/062-support-ticket-audit/spec.md` (confirms SupportTicket's tenant-scoping is now correct, making dispute-mirroring trustworthy)

## Edge Cases

- A `ModerationQueueItem` pointing at a since-deleted product — resolving it
  is treated as a void/no-op with a clear status, never a 500, per the
  doc's own listed risk.
- A dispute raised on a cross-vendor split order — one `MarketplaceDispute`
  per vendor-suborder, per the doc's own listed risk (not one dispute
  covering multiple vendors' lines).
- A single-seller tenant with no vendors at all — the module is dormant for
  that tenant (empty queue, no disputes); dashboards/lists show an explicit
  empty state, never an error, per the doc's own "Marketplace-specific
  scenarios" note.

## Assumptions

- `moderation_sla_hours` falls back to a platform-wide config default when
  a tenant hasn't configured its own value, per the doc's own rule ("SLA
  due times are configurable per tenant... defaulting to a platform-wide
  value").
- Notifications (vendor on approve/reject/suspend; tenant admin on SLA
  breach/new dispute; platform admin on escalation) use the existing,
  already-real `Notification` module's dispatch mechanism — this spec
  triggers them but doesn't redesign the notification module itself.
- How deeply `MarketplaceDispute` duplicates vs. references `SupportTicket`
  data (the doc's own listed open TODO) resolves toward reference-only: the
  dispute row stores the linking `ticket_id` and dispute-specific fields
  (`resolution_type`, `resolved_at`, `resolved_by`) but not a full copy of
  the ticket's own message thread — avoiding data duplication and drift.

## Dependencies

- **Requires**: `Product` (already real), `Vendor` (already real, supplies `tenant_vendors`), `SupportTicket` (already real, tenant-scoping fixed in `062`), `Tenant` (already real, supplies `tenant_settings.vendor_product_auto_publish`/`moderation_sla_hours`).
- **Enables**: Once `Refund` (052) is implemented by a human running `/speckit.implement`, dispute resolutions recorded as `refund` can execute for real without any change to this spec's own recording logic.

## Out of Scope

- A marketplace moderation dashboard UI (doc's own listed TODO) — the underlying read endpoints are built; a dedicated dashboard view is a frontend/reporting concern outside this spec.
- Deep `MarketplaceDispute`/`SupportTicket` data duplication — resolved toward reference-only, per Assumptions.
- Order-operations SLA tracking (split order visibility, vendor fulfillment SLA) — depends on `Order` (050), not yet implemented; this spec's SLA machinery is built generically enough to extend to order operations later, but no order-specific SLA logic is built now.

## Clarifications

_(none — the doc's own two open decisions were resolved directly from
existing real schema and dependency reality, requiring no
`/speckit.clarify` question)_
