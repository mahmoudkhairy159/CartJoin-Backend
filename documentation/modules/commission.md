# Commission Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\MarketplaceOperations\App\Commission`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - marketplace revenue accounting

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
| `type` | enum(percentage, fixed) | default `percentage` |
| `value` | decimal(10,2) | — |
| `priority` | integer | default `0` |
| `status` | enum(active, inactive) | default `active` |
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

## Rules

- Default commission comes from `tenant_vendors.commission_percentage`.
- Category or product-level rules can override default commission by priority.
- Commission is calculated from immutable order item snapshots.
- Refunds and returns create reversal adjustments, not silent edits.
- Vendor admins can view but not alter commission calculations.

## TODOs

- [ ] Add commission preview for tenant admins before vendor approval.
- [ ] Add commission recalculation guardrails for order corrections.
- [ ] Add report exports for vendor statements.
