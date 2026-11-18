# Commission Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (specs/057-commission) — full commission engine with deterministic rule resolution, bcmath calculation, immutable per-order-item snapshots, append-only reversal via the `commission.refund-clawback` port, manual adjustments, settlement queries, and Tenant/Vendor/Admin API surfaces. See the module [README](../../Modules/Commission/README.md).

**Namespace**: `Modules\Commission\App`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - marketplace revenue accounting

## Status and type storage

Commission rule type stores 1 for percentage and 2 for fixed. Status stores 1 for active and 2 for inactive. APIs and filters accept the same wire names, and immutable commission snapshots retain their prior representation.

## Responsibility

Calculates marketplace commission owed by vendors based on vendor-tenant contracts, product category, campaign funding, refunds, returns, tax handling, and settlement periods.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CommissionRule` | `commission_rules` | `tenant_id`, `vendor_id`, `category_id`, `type`, `value`, `priority`, `status` |
| `OrderItemCommission` | `order_item_commissions` | `tenant_id`, `order_id`, `order_item_id`, `vendor_id`, `gross_amount`, `commission_amount` |
| `CommissionAdjustment` | `commission_adjustments` | `tenant_id`, `vendor_id`, `amount`, `reason`, `actor_type`, `actor_id` |

## Database Tables

### `commission_rules`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | nullable |
| `category_id` | bigint unsigned | nullable |
| `type` | unsigned tinyint | 1 percentage (default), 2 fixed |
| `value` | decimal(10,2) | — |
| `priority` | integer | default `0` |
| `status` | unsigned tinyint | 1 active (default), 2 inactive |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(tenant_id, status)`

---

### `order_item_commissions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | — |
| `order_item_id` | bigint unsigned | — |
| `vendor_id` | bigint unsigned | — |
| `gross_amount` | decimal(12,2) | — |
| `commission_amount` | decimal(12,2) | — |
| `commission_percentage` | decimal(5,2) | — |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(order_id)`, `INDEX(order_item_id)`

---

### `commission_adjustments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | — |
| `amount` | decimal(12,2) | — |
| `reason` | text | nullable |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, vendor_id)`

---

## Key Workflows

1. **Order-item confirmation** — `OnOrderItemConfirmedListener` (fired once
   an order item's payment is captured) calls
   `CommissionService::calculate($orderItem)`, which resolves the applicable
   rule (product/category rule → vendor rule → tenant default, by
   `priority`) and writes an `OrderItemCommission` row.
2. **Refund reversal** — when a `Refund` is issued against a commissioned
   order item, `CommissionService::reverse($refund)` writes a negative
   `CommissionAdjustment`, never edits the original `OrderItemCommission` row.
3. **Settlement pickup** — the SettlementPayout module aggregates
   `order_item_commissions` + `commission_adjustments` for a vendor/period
   into a `Settlement`; Commission itself does not group by period.
4. **Manual adjustment** — tenant/platform admin can record a goodwill or
   correction adjustment with a required `reason`, always audit-logged.

## API Endpoints (planned)

```
GET  /api/tenant/v1/commission-rules              tenantPermission:commission.manage
POST /api/tenant/v1/commission-rules               { vendor_id?, category_id?, type, value, priority }
GET  /api/vendor/v1/commissions                    vendorPermission:commission.show — own vendor, current tenant only
GET  /api/tenant/v1/commissions/preview            ?vendor_id=&category_id=&amount= — preview effective rate
```

## Rules

- Default commission comes from `tenant_vendors.commission_percentage`.
- Category or product-level rules can override default commission by priority.
- Commission is calculated from immutable order item snapshots.
- Refunds and returns create reversal adjustments, not silent edits.
- Vendor admins can view but not alter commission calculations.
- Rule precedence is deterministic: highest `priority` wins; ties fall back to the most specific match (product > category > vendor > tenant default).

## Dependencies

`Vendor`, `Order`, `Refund`, `SettlementPayout`, `Tenant`.

## TODOs

- [ ] Add commission preview for tenant admins before vendor approval.
- [ ] Add commission recalculation guardrails for order corrections.
- [ ] Add report exports for vendor statements.

---

## Commission — Business Feature Brief

### Problem & outcome

The marketplace's revenue model: a per-tenant-vendor cut of every vendor sale, computed deterministically and auditable to the cent. Outcome: rate resolution (vendor-tenant pivot override → tenant default → platform default), commission records per order line at placement/capture, and clawback on refunds.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Platform defaults, cross-tenant reports | All tenants |
| Tenant Admin | `auth:tenant-api` | Tenant default + per-vendor rates, category overrides | Own tenant |
| Vendor Admin | `auth:vendor-api` | Read own effective rates + earned/withheld amounts | Own vendor + current tenant |

**MVP stories:** commission row per vendor order line computed on payment capture from resolved gross — acceptance: `bcmath` math, immutable once settled, rate snapshot stored on the row (later rate changes never rewrite history); refund emits a clawback entry, never edits the original.

**Marketplace scenarios:** rates differ per tenant for the same vendor; category-specific rates (Phase 2) resolve most-specific-wins with a recorded resolution trace.

**KPIs / risks / open decisions:** take rate, commission by vendor/category, clawback ratio. Risks: rounding drift across lines (allocate remainder deterministically); discount allocation ambiguity (consumes Coupon's frozen allocation). Open: commission on shipping fees? tax-inclusive or exclusive gross as base?

## Tenancy Ownership (Feature 077)

Rules, order-item commissions, and adjustments are immutable `T-FIN`.
