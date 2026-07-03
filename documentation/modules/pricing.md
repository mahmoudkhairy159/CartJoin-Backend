# Pricing Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

---

## Pricing — Business Feature Brief

### Problem & outcome

Price math is scattered risk: if cart, order, and display each compute prices independently, they will disagree and be manipulable. Outcome: one server-side `PriceResolver` pipeline (base → price list → flash sale → promotion → coupon → tax) producing immutable `PriceQuote`s that Cart/Order snapshot — the single choke point that makes totals trustworthy.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Set base/wholesale/member prices on own catalog | Own tenant |
| Vendor Admin | `auth:vendor-api` | Set prices on own products only (tenant may cap/floor via policy) | Own vendor + current tenant |
| User / Guest | `auth:user-api` / public | Read resolved display prices; request quote previews | One tenant, published items |
| Platform Admin | `auth:admin-api` | None directly (moderation via MarketplaceOperations) | — |

### User stories (MVP)

- As a **vendor admin**, I want to price my variants per tenant workspace, so that I can compete differently per marketplace.
  - Acceptance: price writes dual-scoped; another vendor's variant → **404**; `DECIMAL(10,2)` enforced, negative prices rejected.
- As a **buyer**, I want the cart total to equal what checkout charges, so that there are no surprises.
  - Acceptance: order snapshot equals the last cart resolution at placement time; a mid-checkout flash-sale expiry re-resolves and surfaces the change explicitly (no silent charge difference).
- As a **tenant admin**, I want resolution-order guarantees (flash sale beats price list beats regular), so that promotions behave predictably.
  - Acceptance: property-based tests over the pipeline ordering; source metadata on every quote says which rule won.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — resolved gross per order item feeds Commission; vendor-specific promotions apply only to that vendor's lines.
- **Vendor on multiple tenants** — same SKU, different price per tenant: `product_prices` rows are `(variant, tenant)` scoped.

### Notifications & audit

None to buyers. Audit: price changes (old/new, actor, guard) — required for dispute resolution and vendor accountability.

### KPIs / reports

Price-change frequency per vendor, quote cache hit rate, discount depth distribution.

### Risks & edge cases

Float contamination anywhere in the pipeline (bcmath only, lint rule); coupon+flash-sale stacking rules ambiguity (explicit stacking matrix per tenant setting); timezone edges on `start_at/end_at` windows; cache invalidation on price-list activation.

### Open decisions

1. Can tenants set floor/ceiling policies on vendor prices (MAP enforcement)?
2. Tax-inclusive vs. tax-exclusive display per tenant (`tax_mode`) — resolved in Pricing or in Tax module presentation layer?
