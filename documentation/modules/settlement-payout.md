# Settlement Payout Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\SettlementPayout`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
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

## Database Tables

### `settlements`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | soft ref (no FK) |
| `period_start` | date | — |
| `period_end` | date | — |
| `gross_amount` | decimal(12,2) | default `0` |
| `commission_amount` | decimal(12,2) | default `0` |
| `net_amount` | decimal(12,2) | default `0` |
| `status` | enum(open, closed, paid, disputed) | default `open` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(tenant_id, status)`, `INDEX(tenant_id, period_start, period_end)`

---

### `settlement_lines`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `settlement_id` | bigint unsigned | FK → settlements, cascade |
| `source_id` | bigint unsigned | nullable (nullableMorphs) |
| `source_type` | varchar | nullable (nullableMorphs) |
| `amount` | decimal(12,2) | default `0` |
| `description` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, settlement_id)`

---

### `payouts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | soft ref (no FK) |
| `settlement_id` | bigint unsigned | nullable (soft ref, no FK) |
| `amount` | decimal(12,2) | default `0` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `provider` | varchar | nullable |
| `provider_reference` | varchar | nullable |
| `status` | enum(pending, processing, paid, failed, cancelled) | default `pending` |
| `paid_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(tenant_id, status)`, `INDEX(settlement_id)`

---

### `payout_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `payout_id` | bigint unsigned | FK → payouts, cascade |
| `event_type` | varchar | — |
| `payload` | json | nullable |
| `idempotency_key` | varchar | unique |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, payout_id)`, `INDEX(tenant_id, event_type)`

---

## Rules

- A payout belongs to one vendor and one tenant relationship.
- Vendor admins can view only settlements for their vendor in the current tenant.
- Refunds, chargebacks, and returns after settlement create adjustments in a later settlement.
- Payout credentials are stored in `vendor_payout_accounts` and encrypted.

## TODOs

- [ ] Add settlement closing job and approval workflow.
- [ ] Add payout provider adapter contract.
- [ ] Add reconciliation dashboard for failed or disputed payouts.
