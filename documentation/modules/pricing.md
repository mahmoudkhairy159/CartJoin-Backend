# Pricing Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — `ProductPriceController` surfaces are live on `tenant-api` and `vendor-api`. `PriceQuoteController` is live on `user-api`. `PriceContext`, `PriceQuote`, and `PriceResolver` are fully implemented. Admin surface (`admin-api.php`) is intentionally empty — platform admins access pricing data through MarketplaceOperations.

**Namespace**: `Modules\Pricing`
**Guards**: `auth:tenant-api`, `auth:vendor-api`, public (`auth:user-api`)
**Route files**: `tenant-api.php`, `vendor-api.php`, `user-api.php`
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
| `PriceQuote` | Calculated price, discount, tax, subtotal, currency, and source metadata — fully implemented |
| `PriceContext` | Tenant, User, vendor, channel, currency, date, and quantity — fully implemented |
| `Money` | Decimal-safe amount and currency value object |

## Database Tables

### `product_prices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `variant_id` | bigint unsigned | FK → product_variants, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | nullable; FK → vendors — set when a vendor owns this price row; null for tenant-owned prices |
| `type` | enum(regular, wholesale, member) | default `regular` |
| `price` | decimal(10,2) | — |
| `min_quantity` | integer | default `1` |
| `is_active` | boolean | default `true` — controls whether this price row participates in resolution |
| `start_at` | timestamp | nullable |
| `end_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(variant_id)`, `INDEX(tenant_id)`, `INDEX(vendor_id)`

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

## API Endpoints

### Tenant API Endpoints (`auth:tenant-api`)

Tenant admins manage tenant-owned prices (`vendor_id IS NULL`). All endpoints
are prefixed `api/tenant/v1/`.

```
GET    /api/tenant/v1/product-prices              — list tenant-owned prices (paginated, filterable)
POST   /api/tenant/v1/product-prices              — create a tenant-owned price
GET    /api/tenant/v1/product-prices/{id}         — show a single price (with variant + tenant relations)
PUT    /api/tenant/v1/product-prices/{id}         — update a tenant-owned price
DELETE /api/tenant/v1/product-prices/{id}         — delete a tenant-owned price
```

Permissions required: `pricing.product-prices.show` / `.create` / `.update` / `.destroy`.

### Vendor API Endpoints (`auth:vendor-api`)

Vendor admins manage prices dual-scoped to their `vendor_id` and the current
`tenant_id`. All endpoints are prefixed `api/vendor/v1/`.

```
GET    /api/vendor/v1/product-prices              — list vendor's prices for the current tenant
POST   /api/vendor/v1/product-prices              — create a vendor price
GET    /api/vendor/v1/product-prices/{id}         — show a single price
PUT    /api/vendor/v1/product-prices/{id}         — update a vendor price
DELETE /api/vendor/v1/product-prices/{id}         — delete a vendor price
```

### User API Endpoints (public / `auth:user-api`)

```
GET /api/user/v1/products/{variant}/price-quote?quantity=1
```

Returns a resolved `PriceQuote` for the given `ProductVariant` ID (not a
Product ID). The `{variant}` path parameter is a `ProductVariant` ID.
Tenant is resolved from the authenticated user's context or the
`X-Tenant-ID` header for guests.

## Rules

- Store money as `DECIMAL`, never float.
- Keep regular, compare-at, cost, sale, coupon, tax, and total fields separate.
- Recalculate cart totals immediately before checkout — a stale cart price is never trusted at order placement.
- Cache public catalog prices with tenant, currency, segment, and promotion keys; invalidate on price-list, flash-sale, or promotion changes.
- Price resolution never depends on client-supplied amounts — quantity and variant id are the only trusted client inputs.

## Dependencies

`Product`, `ProductVariant`, `PriceList`, `FlashSale`, `Promotion`, `Coupon`, `Tax`, `Currency`, `Tenant`.

## TODOs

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
