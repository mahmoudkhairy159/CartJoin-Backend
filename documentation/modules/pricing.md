# Pricing Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Pricing`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, public
**Route files**: `tenant-api.php`, `vendor-api.php`, `public-api.php`
**Priority**: P1 - required for checkout correctness

## Responsibility

Centralizes price resolution for product variants, User groups, flash sales, coupons, taxes, currency display, and vendor commission inputs. Pricing is server-side and deterministic; clients never submit trusted totals.

## Price Resolution Order

1. Validate tenant and vendor visibility.
2. Resolve base variant price or active price-list override.
3. Apply active flash-sale override when eligible.
4. Apply automatic promotion adjustments where configured.
5. Apply coupon discount after eligibility checks.
6. Calculate tax according to tenant tax mode and tax class.
7. Produce immutable cart and order price snapshots.

## Data Objects

| Object | Purpose |
|---|---|
| `PriceQuote` | Calculated price, discount, tax, subtotal, currency, and source metadata |
| `PriceContext` | Tenant, User, vendor, channel, currency, date, and quantity |
| `Money` | Decimal-safe amount and currency value object |

## Database Tables

### `product_prices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `variant_id` | bigint unsigned | FK → product_variants, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `type` | enum(regular, wholesale, member) | default `regular` |
| `price` | decimal(10,2) | — |
| `min_quantity` | integer | default `1` |
| `start_at` | timestamp | nullable |
| `end_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(variant_id)`, `INDEX(tenant_id)`

---

## Rules

- Store money as `DECIMAL`, never float.
- Keep regular, compare-at, cost, sale, coupon, tax, and total fields separate.
- Recalculate cart totals immediately before checkout.
- Cache public catalog prices with tenant, currency, segment, and promotion keys.

## TODOs

- [ ] Define `PriceResolver` contract and ordered resolver pipeline.
- [ ] Add price audit snapshots to order items.
- [ ] Add User-group and vendor-specific price overrides.
