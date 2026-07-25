# AuditLog Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 065
> **Module**: `Modules/AuditLog/`

## Overview

AuditLog provides a tamper-evident, append-only trail of who changed what,
when, and from what value to what value — required for security
investigation, dispute resolution, and compliance. It is the recording
mechanism `Wallet` (061) already deferred to as "standard application
logging" pending this module's own implementation.

## Problem / Current State

`Modules/AuditLog/` has a real `AuditLog` model and migration matching the
doc's schema exactly (`tenant_id` nullable for platform-wide events,
polymorphic `auditable`/`actor`, `old_values`/`new_values` json,
append-only `created_at`-only), plus a filter class — but no
Contracts/Services/Repositories/ACL exist. The only wired controller (User
guard) is a default Laravel resource-stub `apiResource` route, despite the
doc's own "Guards" header listing only `admin-api` and `tenant-api` — no
`user-api` at all — and its Actors table explicitly marking Vendor Admin as
"(Phase 2)," not MVP. This out-of-scope User route/stub is removed,
matching the pattern already established for Dashboard (063).

**Scope boundary — the recording mechanism, not a retrofit of every
consumer.** The doc's own "Models With Audit Tracking" table lists 9 other
modules (`Product`, `Order`, `Inventory`, `Payment`, `Coupon`, `Shipping`,
`Tenant`, `Return`/`OrderReturn`, `Review`) that should call this module's
recording API via an `Auditable` trait. Actually retrofitting all 9 modules
is a large, separate cross-cutting task well beyond this spec's own scope —
this rollout already has precedent for scoping a shared-mechanism spec to
building the mechanism itself, not wiring every consumer in the same pass
(BaseModule's 055 `report()` fix touched one shared method, not every
module's exception handling). This spec builds AuditLog's own recording
mechanism and the reusable `Auditable` trait; wiring it onto the 9 listed
modules is explicitly flagged as separate follow-up work.

## Outcome

`Modules/AuditLog` gains a full Contract/Service/Repository stack with an
async (queued), loss-alarmed `record()` method per the doc's own MVP
acceptance criterion; a reusable `Auditable` trait any model can adopt;
read-only (no update/destroy — logs are immutable, per the doc's own rule)
Admin/Tenant query and export endpoints; and the monthly
`PurgeAuditLogsJob` retention job.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Query all logs, security views, retention config | All tenants |
| Tenant Admin | `tenant-api` | Query own tenant's logs | Own tenant |

Vendor Admin is explicitly Phase 2 per the doc's own Actors table — not
built in this pass. User has no capability at all — confirmed by the
doc's own "Guards" header omitting `user-api` entirely; the existing stray
route/stub is removed.

## User Stories

- As a **Tenant Admin**, I want to see who changed a price or a status and when, so that I can resolve a dispute without guessing.
- As a **Platform Admin**, I want a security-relevant change traceable across the whole platform, so that an investigation isn't blocked by missing history.
- As a **developer calling `record()` from anywhere in the codebase**, I want the write to never block the request that triggered it, so that audit logging can't slow down or fail a business operation.

## Functional Requirements

### Recording Mechanism

**REQ-065-001**: `AuditLogServiceInterface::record(string $event, Model $model, array $oldValues = [], array $newValues = [], $actor = null): void` dispatches a queued job that writes one `AuditLog` row, capturing `auditable_type`/`auditable_id`, the resolved `tenant_id` (from the model if tenant-scoped, else `NULL` for platform-wide), `actor_type`/`actor_id`/`actor_name`, `ip_address`/`user_agent`/`url` (from the current request context, captured before queueing), and redacting any field name present in a configurable secrets-redaction list from `old_values`/`new_values`.
- Acceptance: Calling `record()` returns immediately without waiting for the DB write; a queue failure is logged (via `report()`, per `055`'s established convention) rather than silently lost; a field in the redaction list (e.g. `password`) never appears in the stored `old_values`/`new_values`.

### Auditable Trait

**REQ-065-002**: A reusable `Auditable` trait (matching the doc's own documented shape) hooks `created`/`updated`/`deleted`/`restored` model events and calls `record()` automatically for any model that adopts it — but this spec does not itself apply the trait to any of the 9 listed consumer modules (see Out of Scope).
- Acceptance: A test model using the trait produces `AuditLog` rows for each lifecycle event with the correct `old_values`/`new_values` diff; no existing module's model is modified by this spec to adopt the trait.

### Immutable Read-Only Access

**REQ-065-003**: Admin and Tenant surfaces expose only `index`/`show`/`export` — no `store`/`update`/`destroy` endpoint exists anywhere for `AuditLog`, per the doc's own "logs are immutable (no update/delete API)" rule.
- Acceptance: No route exists that could create, modify, or delete an `AuditLog` row via the API; the only write path is `record()` itself, internal to the application.

### Tenant-Scoped Query Access

**REQ-065-004**: A Tenant Admin's query is force-scoped to their own resolved `tenant_id`; a Platform Admin can query cross-tenant (including `tenant_id = NULL` platform-wide rows) or filter to a specific tenant.
- Acceptance: A Tenant Admin's request can never return another tenant's rows, nor platform-wide (`NULL` tenant) rows belonging to a different context than their own tenant's activity.

### Retention and Purge

**REQ-065-005**: `PurgeAuditLogsJob` (scheduled monthly) deletes `AuditLog` rows older than the configured retention period (default 2 years, per the doc), archiving to the configured storage disk first if archival is enabled — per the doc's own "archives old records to S3 before deletion" note (archival destination made configurable, not hardcoded to S3, since no S3 credentials are confirmed configured in this codebase).
- Acceptance: Rows older than the retention window are removed after the job runs; rows within the window are never touched.

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond the model/migration/filter; this section lists gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Guards" header never listing `user-api` at all | Scope/doc mismatch | Low |
| No `AuditLogEvent` backed enum exists despite the migration defining an exact 5-value enum set (`created`/`updated`/`deleted`/`restored`/`custom`) | Constitution Principle III | Medium |

## Success Criteria

- Calling `record()` never blocks or fails the operation that triggered it.
- No secret/redacted field ever appears in a stored audit row.
- No API endpoint can create, modify, or delete an audit row.
- A Tenant Admin's query never returns another tenant's data.

## Tenant Isolation Rules

- `audit_logs.tenant_id` is nullable specifically for platform-wide events,
  per the doc's own schema note; every Tenant-guard read is scoped to a
  real, resolved `tenant_id`, never `NULL`, never the request body.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `AuditLog` | An immutable record of one data-change event | Yes (nullable for platform-wide) |

## Reference Modules

- `BaseModule` (`055-base-module-audit`) — the "build the shared mechanism, don't retrofit every consumer in the same pass" scoping precedent this spec follows for the 9 listed but unwired consumer modules.
- `Dashboard` (`063-dashboard`) — the out-of-scope-stub-removal precedent this spec's User-surface removal follows.

## Documentation Sources

- `documentation/modules/audit-log.md`
- `.specify/memory/constitution.md`
- `specs/055-base-module-audit/spec.md` (the shared-mechanism-scoping precedent)

## Edge Cases

- A model without a `tenant_id` attribute at all adopting the trait (e.g. a
  genuinely platform-level entity) — `record()` stores `tenant_id = NULL`,
  matching the doc's own "platform-wide event" semantics.
- The queue is down/unavailable when `record()` is called — the job stays
  queued (Laravel's standard behavior) and processes once the queue
  recovers; this is the "loss-alarmed" part of the doc's own acceptance
  criterion — a queue-health monitoring concern, not something this spec
  builds new infrastructure for (existing queue monitoring, if any, covers
  it).

## Assumptions

- Field-level redaction is driven by a configurable list of field names
  (e.g. `password`, `token`, `secret`) rather than a per-model registry —
  the doc's own "field-level redaction registry" risk note is satisfied by
  a simple, centrally-configured denylist for this MVP; a more granular
  per-model registry is a future refinement, not required to close this gap.
- Archival-before-deletion (REQ-065-005) uses Laravel's configured default
  filesystem disk, not hardcoded to S3, since no S3 credentials are
  confirmed configured anywhere in this codebase's existing config; the
  job's own configuration makes the disk swappable.
- The 9 listed consumer modules (Product, Order, Inventory, Payment,
  Coupon, Shipping, Tenant, OrderReturn, Review) adopting the `Auditable`
  trait is explicitly out of scope — a separate, larger follow-up task per
  Assumptions/Out of Scope.

## Dependencies

- **Requires**: None.
- **Enables**: `Wallet` (061) and any other module can now optionally adopt real audit logging instead of standard application logging, once a human decides to retrofit them (separate follow-up work).

## Out of Scope

- Retrofitting the `Auditable` trait onto any of the 9 listed consumer modules (Product, Order, Inventory, Payment, Coupon, Shipping, Tenant, OrderReturn, Review) — a separate, larger cross-cutting task, not this spec's own scope.
- Vendor Admin visibility — explicitly Phase 2 per the doc's own Actors table.
- A per-model field-level redaction registry (vs. this MVP's simple global denylist) — a future refinement.
- Dual-visibility flags for vendor-affecting actions (doc's own "Marketplace scenarios" note) — depends on the Vendor Phase 2 work above.

## Clarifications

_(none — the doc's own MVP acceptance criteria and scope boundaries are
explicit enough that no open decision required a `/speckit.clarify`
question; the retrofit-scope boundary follows directly from this rollout's
own established `055` precedent)_
