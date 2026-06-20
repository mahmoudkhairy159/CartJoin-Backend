# Settlement Payout Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\SettlementPayout`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - vendor marketplace financial operations

## Responsibility

Groups captured order revenue, commissions, refunds, fees, and adjustments into vendor payout statements. Supports payout scheduling, approval, export, provider references, and reconciliation.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Settlement` | `settlements` | `tenant_id`, `vendor_id`, `period_start`, `period_end`, `gross_amount`, `commission_amount`, `net_amount`, `status` |
| `SettlementLine` | `settlement_lines` | `tenant_id`, `settlement_id`, `source_type`, `source_id`, `amount`, `description` |
| `Payout` | `payouts` | `tenant_id`, `vendor_id`, `settlement_id`, `amount`, `currency_id` (FK→currencies), `provider`, `status`, `paid_at` |
| `PayoutEvent` | `payout_events` | `tenant_id`, `payout_id`, `event_type`, `payload`, `idempotency_key` |

## Rules

- A payout belongs to one vendor and one tenant relationship.
- Vendor admins can view only settlements for their vendor in the current tenant.
- Refunds, chargebacks, and returns after settlement create adjustments in a later settlement.
- Payout credentials are stored in `vendor_payout_accounts` and encrypted.

## TODOs

- [ ] Add settlement closing job and approval workflow.
- [ ] Add payout provider adapter contract.
- [ ] Add reconciliation dashboard for failed or disputed payouts.
