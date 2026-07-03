# Settlement Payout Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

## Key Workflows

1. **Period close** — `GenerateSettlementJob` (scheduled, per tenant's
   configured payout cadence — weekly/biweekly/monthly) aggregates
   `order_item_commissions` and `commission_adjustments` for a vendor within
   `[period_start, period_end]` into a `Settlement` (`status = open` →
   `closed` once the job finishes writing `SettlementLine` rows).
2. **Approval** — tenant admin reviews a `closed` settlement and approves it
   for payout, or flags it `disputed` (e.g. pending refund investigation).
3. **Payout execution** — an approved settlement creates a `Payout` in
   `pending`; `PayoutService::execute()` calls the configured payout
   provider adapter using the vendor's `vendor_payout_accounts` credentials,
   and records `PayoutEvent`s (idempotency-keyed) as the provider confirms.
4. **Late adjustment** — a refund/chargeback that lands after a settlement
   has closed is **not** retroactively edited; it is carried into the
   vendor's *next* settlement as a negative `SettlementLine`.

## API Endpoints (planned)

```
GET   /api/tenant/v1/settlements                    tenantPermission:settlements.show
POST  /api/tenant/v1/settlements/{id}/approve        tenantPermission:settlements.approve
GET   /api/vendor/v1/settlements                     vendorPermission:settlements.show — own vendor, current tenant only
GET   /api/vendor/v1/payouts                         vendorPermission:payouts.show
GET   /api/admin/v1/payouts/reconciliation           permission:payouts.reconcile — cross-tenant failed/disputed view
```

## Rules

- A payout belongs to one vendor and one tenant relationship.
- Vendor admins can view only settlements for their vendor in the current tenant.
- Refunds, chargebacks, and returns after settlement create adjustments in a later settlement.
- Payout credentials are stored in `vendor_payout_accounts` and encrypted.
- A settlement cannot be re-opened once `paid` — corrections always flow forward into the next period, preserving an immutable financial trail.

## Dependencies

`Vendor`, `Commission`, `Order`, `Refund`, `Currency`, `AuditLog`.

## TODOs

- [ ] Add settlement closing job and approval workflow.
- [ ] Add payout provider adapter contract.
- [ ] Add reconciliation dashboard for failed or disputed payouts.

---

## SettlementPayout — Business Feature Brief

### Problem & outcome

Vendors must get paid what they're owed, on schedule, with a statement that survives an audit. Outcome: settlement periods per tenant-vendor pair aggregating captured sales − commission − refunds − adjustments, a payout state machine (`open → closed → approved → paid`), and immutable statements against verified payout accounts.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Close/approve settlements, record payouts, adjustments | Own tenant |
| Vendor Admin | `auth:vendor-api` | View own statements/balances per workspace; manage payout account (verification via Vendor module) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant reconciliation, holds | All tenants |

**MVP stories:** scheduled job closes periods per `payout_schedule` (pivot setting) — acceptance: closed statement lines reference every contributing order/refund/commission row; totals reproducible from sources; payout only to a **verified** payout account; wrong-workspace statement → **404**.

**Marketplace scenarios:** the same vendor has independent settlement calendars and balances per tenant; refund after period close lands as an adjustment in the next open period, never rewrites a closed statement.

**KPIs / risks / open decisions:** payout latency, balance aging, adjustment volume. Risks: negative balances after heavy refunds (carry forward vs invoice vendor); duplicate payout execution (idempotent payout reference). Open: manual bank-transfer recording in MVP vs gateway payouts (Stripe Connect-style) later? holdback/reserve percentage policy?
