# Marketplace Operations Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\MarketplaceOperations`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - operating a multi-vendor marketplace safely

## Responsibility

Coordinates operational workflows that cut across vendor onboarding, catalog moderation, order routing, SLA tracking, disputes, commission, settlement, fraud review, support escalation, and marketplace health.

## Capabilities

| Capability | Description |
|---|---|
| Vendor onboarding queue | Applications, documents, approval, rejection, suspension (built in `Vendor`; this module adds the cross-tenant queue view) |
| Catalog moderation | Product review, rejection reasons, policy violations, appeal workflow |
| Order operations | Split order visibility, vendor fulfillment SLA, escalation |
| Dispute operations | User-vendor disputes, support tickets, refund/return mediation |
| Financial operations | Commission, settlement, payout, adjustments, reconciliation |
| Trust and safety | Abuse detection, fraud flags, restricted products, audit evidence |

## Key Entities

| Model | Table | Purpose |
|---|---|---|
| `ModerationQueueItem` | `moderation_queue_items` | `tenant_id`, `subject_type` (`product`/`vendor`/`review`), `subject_id`, `status` (`pending`/`approved`/`rejected`/`escalated`), `assigned_to`, `sla_due_at` |
| `MarketplaceDispute` | `marketplace_disputes` | `tenant_id`, `vendor_id`, `order_id?`, `raised_by_type/id`, `status`, `resolution_type` (`refund`/`replacement`/`dismissed`), linked `SupportTicket` |
| `SlaBreachLog` | `sla_breach_logs` | `tenant_id`, `queue_item_id`, `breached_at`, `escalated_to` |

This module does not own catalog, order, or vendor tables — it orchestrates
workflows and SLA tracking **on top of** `Product`, `Order`, `Vendor`,
`Commission`, `SettlementPayout`, and `SupportTicket`.

## Key Workflows

1. **Product moderation** — new/updated vendor product submissions create a
   `ModerationQueueItem`; a tenant admin approves (publishes) or rejects
   (with a reason code, notifying the vendor). SLA timer starts at
   submission.
2. **SLA breach** — `CheckModerationSlaJob` (scheduled) flags overdue queue
   items, writes `SlaBreachLog`, and escalates to platform admin per tenant
   configuration.
3. **Dispute resolution** — a User or Vendor raises a dispute (via
   `SupportTicket`), which is mirrored into `MarketplaceDispute` for
   tracking; tenant/platform admin mediates and records a resolution that
   can trigger `Refund` or `Return` workflows.
4. **Bulk vendor actions** — platform admin can bulk-approve/suspend vendors
   across tenants (respecting each tenant's own approval state in
   `tenant_vendors`), used for abuse response.

## API Endpoints (planned)

```
GET   /api/tenant/v1/marketplace/moderation-queue        tenantPermission:marketplace.moderate
POST  /api/tenant/v1/marketplace/moderation-queue/{id}/approve
POST  /api/tenant/v1/marketplace/moderation-queue/{id}/reject   { reason }
GET   /api/admin/v1/marketplace/disputes                 permission:marketplace.disputes.manage
POST  /api/admin/v1/marketplace/disputes/{id}/resolve     { resolution_type, note }
GET   /api/admin/v1/marketplace/sla-breaches              permission:marketplace.sla.view
```

## Rules

- Platform admins can operate across tenants with explicit permissions.
- Tenant admins operate only their own tenant marketplace.
- Vendor admins operate only their assigned vendor and approved tenant workspace, and can view (not resolve) disputes they are party to.
- Cross-module operations orchestrate through services and events, not direct table mutations — e.g. resolving a dispute as "refund" calls into `RefundService`, it never writes to `payments`/`refunds` tables directly.
- SLA due times are configurable per tenant (`tenant_settings.moderation_sla_hours`), defaulting to a platform-wide value.

## Dependencies

`Vendor`, `VendorAdmin`, `Product`, `Order`, `Commission`, `SettlementPayout`, `SupportTicket`, `Tenant`.

## TODOs

- [ ] Define operational queues and status taxonomies.
- [ ] Add marketplace moderation dashboard.
- [ ] Add SLA breach events and escalation notifications.
- [ ] Decide how deeply `MarketplaceDispute` should duplicate vs. reference `SupportTicket` data.

---

## MarketplaceOperations — Business Feature Brief

### Problem & outcome

Running a multi-vendor marketplace requires operational muscle the CRUD modules don't provide: who approves this product, who chases this late shipment, who arbitrates this dispute, and is any vendor abusing the platform? Outcome: tenant and platform staff get moderation queues with SLAs, a dispute ledger tied to support tickets, and cross-tenant trust-and-safety tooling — all orchestrating existing modules rather than duplicating their data.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Platform Admin | `auth:admin-api` | Cross-tenant queues, dispute resolution, bulk vendor actions, SLA breach review | All tenants |
| Tenant Admin | `auth:tenant-api` | Own moderation queue (approve/reject/escalate), own disputes, SLA config | Own tenant |
| Vendor Admin | `auth:vendor-api` | View own submissions' moderation status; view (not resolve) disputes they are party to | Own vendor + current tenant |
| User | `auth:user-api` | Raise disputes via SupportTicket (mirrored here) | Own orders/tickets |

### User stories (MVP)

- As a **tenant admin**, I want a queue of pending vendor product submissions with an SLA timer, so that nothing sits unreviewed.
  - Acceptance: approve publishes the product; reject requires a reason code and notifies the vendor admin; overdue items appear flagged and escalate per config.
- As a **vendor admin**, I want to see why my product was rejected, so that I can fix and resubmit.
  - Acceptance: rejection reason + policy link visible only for my vendor's submissions in my current workspace; resubmission re-enters the queue (new SLA).
- As a **platform admin**, I want to suspend an abusive vendor across all tenants in one action, so that fraud response is fast.
  - Acceptance: each affected `tenant_vendors` row transitions to `suspended` with an audit trail; tenant admins are notified; in-flight orders complete unless flagged.

### Marketplace-specific scenarios

- **Single-seller tenant** — module is dormant (no queue, no vendor disputes); dashboards show empty states, not errors.
- **Multi-vendor tenant** — full moderation + dispute + SLA machinery active.
- **Vendor on multiple tenants** — moderation status is per tenant: approved on tenant A says nothing about tenant B; platform-level suspension overrides all.

### Workflow / state machine

```mermaid
stateDiagram-v2
    [*] --> pending: vendor submits
    pending --> approved: tenant admin approves
    pending --> rejected: reject + reason
    pending --> escalated: SLA breach
    escalated --> approved
    escalated --> rejected
    rejected --> pending: vendor resubmits
```

### Notifications & audit

Notify vendor admin on approve/reject/suspend; tenant admin on SLA breach and new dispute; platform admin on escalation. Audit: every queue decision (actor, reason), every dispute resolution, every bulk action with affected-row list.

### KPIs / reports

Median time-to-moderate, SLA breach rate, rejection rate by vendor, dispute volume/resolution time, suspended-vendor count.

### Risks & edge cases

Queue item pointing at a deleted subject (resolve as void, don't 500); dispute raised on a cross-vendor split order (one dispute per vendor-suborder); double-resolution race (optimistic lock on `moderation_queue_items.status`).

### Open decisions

1. Is moderation mandatory for all vendor products or configurable per tenant (`auto_publish_products` on the pivot)?
2. Does dispute resolution write refunds directly via `RefundService`, or only recommend and require a second approval?
