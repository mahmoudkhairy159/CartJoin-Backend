# Marketplace Operations Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\MarketplaceOperations`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - operating a multi-vendor marketplace safely

## Responsibility

Coordinates operational workflows that cut across vendor onboarding, catalog moderation, order routing, SLA tracking, disputes, commission, settlement, fraud review, support escalation, and marketplace health.

## Capabilities

| Capability | Description |
|---|---|
| Vendor onboarding queue | Applications, documents, approval, rejection, suspension |
| Catalog moderation | Product review, rejection reasons, policy violations, appeal workflow |
| Order operations | Split order visibility, vendor fulfillment SLA, escalation |
| Dispute operations | User-vendor disputes, support tickets, refund/return mediation |
| Financial operations | Commission, settlement, payout, adjustments, reconciliation |
| Trust and safety | Abuse detection, fraud flags, restricted products, audit evidence |

## Rules

- Platform admins can operate across tenants with explicit permissions.
- Tenant admins operate only their own tenant marketplace.
- Vendor admins operate only their assigned vendor and approved tenant workspace.
- Cross-module operations orchestrate through services and events, not direct table mutations.

## TODOs

- [ ] Define operational queues and status taxonomies.
- [ ] Add marketplace moderation dashboard.
- [ ] Add SLA breach events and escalation notifications.
