# Commission Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\MarketplaceOperations\App\Commission`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`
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
