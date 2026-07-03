# Pricing Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Pricing`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, public
**Route files**: `tenant-api.php`, `vendor-api.php`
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

## Key Workflows

1. **Catalog display price** — `PriceResolver::forDisplay(PriceContext)` runs
   steps 2–3 of the resolution order only (base price + active flash sale),
   cached per tenant/currency/segment, used for listing pages.
2. **Cart-line price** — `PriceResolver::forCart(PriceContext)` runs the full
   1–6 pipeline (adds promotion + coupon + tax) and is recalculated on every
   cart mutation (add/remove/qty change/coupon apply) — never trusted from
   the client.
3. **Checkout price freeze** — at order placement, the final `PriceQuote` per
   line is copied into an immutable order-item snapshot (`unit_price`,
   `tax_amount`, `discount_amount`) so later catalog price changes never
   retroactively alter a placed order.
4. **Vendor commission input** — the resolved `gross_amount` per order item
   (before tax) is the input the Commission module uses to calculate
   `commission_amount` — Pricing never calculates commission itself.

## API Endpoints (planned)

```
GET /api/user/v1/products/{id}/price-quote     ?quantity=1  — public, tenant-scoped preview price
```

Most pricing is consumed internally by Cart/Order/Checkout services rather
than exposed as a standalone endpoint surface.

## Rules

- Store money as `DECIMAL`, never float.
- Keep regular, compare-at, cost, sale, coupon, tax, and total fields separate.
- Recalculate cart totals immediately before checkout — a stale cart price is never trusted at order placement.
- Cache public catalog prices with tenant, currency, segment, and promotion keys; invalidate on price-list, flash-sale, or promotion changes.
- Price resolution never depends on client-supplied amounts — quantity and variant id are the only trusted client inputs.

## Dependencies

`Product`, `ProductVariant`, `PriceList`, `FlashSale`, `Promotion`, `Coupon`, `Tax`, `Currency`, `Tenant`.

## TODOs

- [ ] Define `PriceResolver` contract and ordered resolver pipeline.
- [ ] Add price audit snapshots to order items.
- [ ] Add User-group and vendor-specific price overrides.
