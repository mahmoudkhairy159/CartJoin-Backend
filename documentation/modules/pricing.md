# Pricing Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — `ProductPriceController` surfaces are live on `tenant-api` and `vendor-api`. `PriceQuoteController` is live on `user-api`. `PriceContext`, `PriceQuote`, and `PriceResolver` are fully implemented. Admin surface (`admin-api.php`) is intentionally empty because no direct admin write surface is currently defined.

> **Compliance audit:** spec `036-pricing-audit` implemented and merged (code verified 2026-07-31). See "Audit notes (036)" below for the vendor workspace resolution, the cross-module read contracts, and the open defects it surfaced.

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
| `start_at` | timestamp | nullable — NULL means open-ended in the past |
| `end_at` | timestamp | nullable — NULL means open-ended in the future |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(variant_id)`, `INDEX(tenant_id)`, `INDEX(vendor_id)`, plus
`UNIQUE(variant_id, tenant_id, vendor_id, type, min_quantity)`.

There is **no `is_active` column** — a row's availability is the
`start_at`/`end_at` window alone. The `active` list filter is defined against
that window, not a flag.

**Future migrations in this module must use
`foreignId(...)->constrained(...)->cascadeOnDelete()`** for tenant/vendor/variant
foreign keys, per constitution Principle V. The existing `product_prices`
migration uses `unsignedBigInteger` + manual `$table->foreign(...)`; it is
functionally equivalent (the cascades are present) and is **intentionally not
rewritten** — REQ-036-006 governs new migrations only, and editing a shipped
migration's column definitions is out of scope.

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

**Every vendor request must send `X-Tenant-ID`.** The active tenant workspace is
resolved by `Modules\Vendor`'s shared `ResolveVendorTenantMiddleware`, mounted on
the whole `api/vendor` group in Pricing's `RouteServiceProvider`. It validates
an `approved` `tenant_vendors` row for the authenticated vendor and merges the
resolved `tenant_id` into the request. A missing, non-numeric, unknown or
non-approved value returns **404** — never 403 — with a body identical across
all four cases, so a caller cannot probe which applies (anti-enumeration).

The middleware is **reused, not reimplemented**: `VendorAdmin` (031), `Settings`
(032), `Brand` (034) and `Product` (035) mount the same class. This deviates
from `036-pricing-audit`'s `tasks.md` T002/T003, which predate `030` and asked
for a Pricing-local copy registered in `PricingServiceProvider`; a fifth
divergent copy of a NON-NEGOTIABLE security check is worse than reuse, and route
groups belong in `RouteServiceProvider`.

Controllers read the merged `tenant_id` **lazily, inside each action** — never in
the constructor. Laravel instantiates a controller once to gather
constructor-bound middleware, *before* the route middleware pipeline runs, so a
constructor-captured workspace is always null (the bug `030` shipped).

Permissions required: `pricing.product-prices.show` / `.create` / `.update` / `.destroy`.

### User API Endpoints (public / `auth:user-api`)

```
GET  /api/user/v1/products/{variant}/price-quote?mode=display&quantity=1&currency_id=1
POST /api/user/v1/price-quotes/display
```

The display endpoints use `ProductVariant` IDs. A batch accepts up to 50
IDs in `variant_ids` and an optional `quantity` and display `currency_id`.
Both work for guests and signed-in buyers in the resolved tenant. The
authenticated buyer and group eligibility come from server-side state. A
single unavailable variant returns `404`. A batch omits unavailable variants.

Display and cart select prices in the active cart’s payable currency. Guests
and buyers without an active cart use the configured default. When a display
currency differs, Pricing resolves the payable unit price first and Currency
converts it once for display. If the conversion is unavailable, the
storefront can fall back to the payable amount. Display quotes return the unit
amount after an eligible flash sale. The cart calculates its additional
discounts, tax, shipping, and tender adjustments separately.

Single-variant display quotes also show upcoming price-list quantity breaks
that change the unit amount for this buyer. Each quantity uses the same
evaluation time, currency, and flash-sale rules as the current unit price.
The storefront limits its quantity-break choices to the available stock.

The single-variant route also supports the original quote mode without the
`mode` parameter. Its source metadata is restricted to buyer-facing fields.
See the [API wire contract](../api-reference.md#pricing-price-quote-preview).

## Rules

- Store money as `DECIMAL`, never float.
- Keep regular, compare-at, cost, sale, coupon, tax, and total fields separate.
- Recalculate cart totals immediately before checkout — a stale cart price is never trusted at order placement.
- Public composition and SEO use public catalog fields. Buyer quotes send `Cache-Control: private, no-store` and stay out of shared catalog and search caches.
- Resolve price eligibility on the server. Request data provides variant IDs, quantity, and an optional display currency.

## Phase 2 rollout

Apply the additive order-item snapshot migration before the new backend
handles checkout traffic. Deploy the quote routes before the storefront
bundle. Keep the Phase 1 audience rules active. Compare the payable unit
amount for the same SKU and quantity across
the product page and the cart. Check guest and member prices, logout and login,
flash-sale expiry, different display currencies, and existing carts with a
different payable currency. Because buyers can change quantities in the cart,
compare amounts at the same quantity and before cart-only adjustments.

`PRICING_VENDOR_TIER_TENANTS` enables vendor Regular tiers for the comma-separated
tenant IDs listed. The order is eligible store price-list entry, eligible
vendor Regular tier, store Regular tier, then catalog variant price. Verify
the approved vendor relationship and test a purchase in that workspace before
enabling a store. `CHECKOUT_REQUIRE_QUOTE_REVISION_TENANTS` requires the
checkout revision for supported stores after their storefront sends it.
Both settings start empty. The existing revision mismatch response remains
available to clients in all stores.

## Dependencies

`Product`, `ProductVariant`, `PriceList`, `FlashSale`, `Promotion`, `Coupon`,
`Tax`, `Currency`, `Tenant`, `Vendor`.

`Coupon`, `FlashSale`, `Promotion` and `PriceList` are read **through contracts
owned by those modules**, not through their Eloquent models — see "Cross-module
read contracts" below. `documentation/dependency-map.md` was corrected to match
(REQ-036-004).

## Cross-module read contracts

Each upstream module owns the interface, DTO, implementation and container
binding for the data Pricing needs:

| Module | Contract | Implementation | Consumed by |
|---|---|---|---|
| `FlashSale` | `FlashSalePriceResolverInterface` | `FlashSalePriceResolver` | `FlashSaleStage` |
| `PriceList` | `PriceListResolverInterface` | `PriceListResolver` | `BasePriceStage` |
| `Promotion` | `PromotionPriceResolverInterface` | `PromotionPriceResolver` | `PromotionStage` |
| `Coupon` | `CouponPriceResolverInterface` | `CouponPriceResolver` | `CouponStage` |

Stages inject the interface by constructor and never import a sibling's models,
so those modules can change their schema without breaking price resolution
(constitution Principle II). Money arithmetic, the stacking matrix and the
`source` metadata stay in Pricing — the contracts return plain DTOs of scalars
and never reference `PriceContext`, which would invert the dependency direction.

`PromotionStage` resolves variant → `product_id` itself and passes the id across
the boundary, so `Promotion` needs no dependency on `Modules\Product`.

**Placement deviates from `036-pricing-audit`'s Clarification**, which asked for
the interfaces under `Modules/Pricing/App/Contracts` on the stated grounds that
`FlashSalePriceResolverInterface` already lives there. It does not — it lives in
`Modules/FlashSale`, which is exactly why `FlashSaleStage` carries no Eloquent
dependency. Pricing-owned interfaces would have required Pricing-owned adapters
still importing the siblings' models, relocating the violation instead of
removing it. Confirmed with the human before implementing.

`TaxStage` still imports `Modules\Tax`'s model directly — the same class of gap,
explicitly out of `036`'s scope and awaiting a `TaxResolverInterface`.

## Tenant / vendor scoping

- `ProductPriceService::createOne()` strips any body-supplied `tenant_id` and
  `vendor_id` and stamps both from resolved scope.
- `scopeForCurrentGuard()` returns tenant-owned rows (`vendor_id IS NULL`) for
  `tenant-api`, and `vendor_id` + workspace `tenant_id` for `vendor-api`.
- Tenant price writes require an integer `variant_id` on create and validate it
  when supplied on update. A variant outside the tenant catalog and a missing
  variant return the same 404 with an `errors.variant_id` field message.
- The vendor branch takes its tenant from the middleware-merged request value,
  **not** from the shared `App\Traits\ResolvesTenantContext` trait: that trait's
  vendor branch reads `VendorAdmin.tenant_id`, a column that does not exist. The
  trait is fixed separately; Pricing simply stops relying on that branch. Before
  `036` this made the whole vendor surface non-functional — `show`/`update`/
  `destroy` 404'd on every row and `store` could not stamp a tenant.
- Pricing has **no admin surface**. `036` removed two unreachable
  `currentGuardIsAdmin()` branches (one trusting a body-supplied `tenant_id` in
  `createOne()`, one returning an entirely unscoped query in
  `scopeForCurrentGuard()`). A future admin controller must be built and audited
  with its own tenant handling rather than resurrecting dormant trust logic.

## Filtering

`ProductPriceFilter` supports `tenantId`, `vendorId`, `variantId`, `type`,
`minQty`, `priceRange`, `dateRange` and `active`.

`active=1` returns rows inside their `start_at`/`end_at` window; `active=0`
returns the complement (not yet started, or already ended). There is no
`is_active` column. Before `036` the filter method was named `activeOnly()`,
which eloquentfilter never matched to the `active` request key, so the filter
silently did nothing.

## Audit notes (036)

Test suite: `Modules/Pricing/tests`, already registered in `phpunit.xml`.
`036` added `ProductPriceVendorDualScopingTest`, `ProductPriceActiveFilterTest`
and `PriceResolverFullPipelineTest`, and extended `ProductPriceTypeTest`.
**These were written but not executed** — per explicit human direction for this
implementation run.

Open defects found while extracting the contracts, preserved verbatim rather
than fixed under a dependency-direction refactor, each needing its own spec:

1. **Price-list overrides never resolve.** `BasePriceStage` (now
   `PriceListResolver`) filters `price_lists` on a `currency` column that does
   not exist — the table stores `currency_id` (FK to `currencies`). The lookup
   raises an SQL error on every base-price resolution.
2. **Promotions never apply.** `PromotionStage` (now `PromotionPriceResolver`)
   compares `promotions.status` — a string enum
   (`draft|active|ended|cancelled`) — against boolean `true`.
3. **Tax class lookup targets a missing column.** `TaxStage` filters `taxes` on
   `tax_class_id`, which the table does not have; reached only when a product
   carries a `tax_class_id`.
4. **Display-cache invalidation never matches.** `ProductPriceService::forgetDisplayCacheFor()`
   forgets `price:display:{tenant}:{variant}` while `PriceResolver::displayCacheKey()`
   builds `price:display:{tenant}:{variant}:{currency}:{segment}:{qty}`.
5. **`IndexProductPriceRequest` is dead on both surfaces** — both `index()`
   methods type-hint plain `Illuminate\Http\Request`, so its `active`, `type`
   and `per_page` rules never run.
6. **`ProductPriceResource` exposes `is_active`**, which is always null (no such
   column).
7. `config/acl.php` declares admin permission keys while `routes/admin-api.php`
   is empty.

## TODOs

- [ ] Add price audit snapshots to order items.
- [ ] Add vendor-specific price overrides. *(User-group overrides already work:
      `PriceContext::$userGroupId` feeds the price-list lookup in
      `BasePriceStage` — blocked in practice by open defect 1 above.)*
- [ ] Fix the seven open defects listed under "Audit notes (036)".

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
| Platform Admin | `auth:admin-api` | None directly | — |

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

## Tenancy Ownership (Feature 077)

Product prices are `T` and resolve exclusively through the current tenant context.
