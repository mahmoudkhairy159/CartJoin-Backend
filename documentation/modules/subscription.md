# Subscription Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Planned — P2 (Phase 13, platform operations). No module folder yet.
> Confirmed in roadmap by product owner 2026-07-03.

**Namespace**: `Modules\Subscription` (to be scaffolded)
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — SaaS monetization of the platform itself

## Responsibility

Bills **tenants** for using the platform: subscription plans (tier, limits,
features), billing cycles, trials, plan upgrades/downgrades, dunning, and
enforcement of plan limits (products, vendors, staff seats, storage). This is
platform-level SaaS billing — it is unrelated to buyer-facing product
subscriptions (a possible separate Phase 3+ feature of the Product module).

## Subscription — Business Feature Brief

### Problem & outcome

The platform owner has no way to monetize tenants: every tenant currently gets
unlimited products, vendors, and staff for free. Outcome: platform admin
defines plans, every tenant holds exactly one active subscription, limits are
enforced at write-time in owning modules, and expired/unpaid tenants degrade
gracefully (read-only storefront, then suspension) instead of hard-deleting.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Platform Admin | `auth:admin-api` | Plan CRUD, assign/override tenant subscriptions, comp/extend trials, view billing health | All tenants |
| Tenant Owner/Admin | `auth:tenant-api` | View own plan + usage, upgrade/downgrade, update billing method, download invoices | Own tenant only |
| Vendor Admin | `auth:vendor-api` | None (plan limits surface indirectly, e.g. "tenant vendor quota reached" on onboarding) | — |
| User | `auth:user-api` | None | — |

### User stories (MVP)

- As a **platform admin**, I want to define plans (name, price, cycle, limits JSON), so that tenants can be billed consistently.
  - Acceptance: plan create/update never mutates historical invoices; deactivating a plan hides it from signup but keeps existing subscribers.
- As a **tenant owner**, I want to see my current plan, usage vs. limits, and next invoice date, so that I can manage costs.
  - Acceptance: usage counters (products, vendors, staff) match live counts; wrong-tenant subscription access returns **404**.
- As a **platform admin**, I want unpaid subscriptions to enter dunning (retry schedule + notifications) before suspension, so that churn is minimized.
  - Acceptance: state machine `trialing → active → past_due → suspended → cancelled` with configurable grace days; suspension makes the tenant storefront read-only, never deletes data.
- As a **tenant owner**, I want to upgrade mid-cycle with proration, so that I can grow without waiting for renewal.
  - Acceptance: proration computed server-side with `bcmath`; downgrade blocked if current usage exceeds the target plan's limits (422 with the violating limit named).

### User stories (Phase 2+)

- Per-tenant custom (negotiated) plans; annual billing with discount; usage-based add-ons (extra vendor seats); reseller/partner billing.

### Marketplace-specific scenarios

- **Single-seller tenant** — plan limits on products/staff only; vendor quota irrelevant (0).
- **Multi-vendor tenant** — plan tier gates `max_vendors`; hitting the cap blocks new `tenant_vendors` approvals with a clear error, never silently.
- **Vendor on multiple tenants** — vendor is unaffected by one tenant's suspension; their workspace list simply hides suspended tenants.

### Data ownership

| Entity | tenant_id | vendor_id | Global |
|--------|-----------|-----------|--------|
| `subscription_plans` | — | — | ✅ platform-owned |
| `tenant_subscriptions` | ✅ (unique — one active per tenant) | — | — |
| `subscription_invoices` | ✅ | — | — (immutable after issue) |
| `subscription_usage_snapshots` | ✅ | — | — |

### Workflow / state machine

```mermaid
stateDiagram-v2
    [*] --> trialing: tenant provisioned
    trialing --> active: first payment captured
    trialing --> expired: trial ends unpaid
    active --> past_due: renewal charge fails
    past_due --> active: dunning retry succeeds
    past_due --> suspended: grace period exhausted
    suspended --> active: manual payment / admin restore
    active --> cancelled: tenant cancels (end of cycle)
    suspended --> cancelled: admin cancels
```

### Integrations & dependencies

Upstream: `Tenant` (provisioning hook seeds trial), `Payment` (charge/webhook
infrastructure reused for platform billing), `Currency`. Downstream consumers
of limits: `Product`, `Vendor`, `TenantAdmin` (seat checks). Events emitted:
`SubscriptionActivated`, `SubscriptionPastDue`, `SubscriptionSuspended`,
`PlanLimitReached`.

### Notifications & audit

Notify tenant owner on: trial ending (T-7/T-1), payment failed (each dunning
attempt), suspension, renewal receipt. Notify platform admin on: dunning
exhaustion, high-value cancellations. Audit: every plan change, override,
comp, proration calculation, and state transition (old/new values).

### KPIs / reports

MRR, churn rate, trial→paid conversion, past-due aging, plan distribution,
limit-utilization per tenant (upsell signals).

### Risks & edge cases

Webhook replay double-activating a cycle (idempotency keys); clock-boundary
proration errors (always compute in tenant timezone, store UTC); suspending a
tenant mid-checkout of its buyers (grace: complete in-flight orders, block new
carts); plan-limit race on concurrent writes (enforce via atomic COUNT checks
in the owning module's service, not client-side).

### Open decisions

1. Payment rails for platform billing: reuse the Payment module's gateways or a dedicated PSP account (Stripe Billing)?
2. Do suspended tenants keep API read access for export, and for how long before data archival?
3. Are plan limits hard (block writes) or soft (allow + notify) for the first release?

## Related Docs

- [Tenant module](tenant.md) — provisioning hook
- [Payment module](payment.md) — charge + webhook infrastructure
- [planning/21-platform-operations.md](../planning/21-platform-operations.md)
