# Pricing Module

> **Status**: Draft
> **Phase**: Cross-cutting — consumed by Phase 1 (catalog display), Phase 3 (cart),
> Phase 4 (orders/checkout), Phase 5 (commission input), Phase 11 (price lists).
> **Feature ID**: 017

## Overview

Pricing is the platform's single server-side choke point for resolving what a
product variant costs. Cart, order, checkout, display, and commission-input all
consume one deterministic `PriceResolver` pipeline
(tenant/vendor validation → base/price-list → flash sale → promotion → coupon → tax)
producing immutable `PriceQuote` snapshots. Clients may never submit trusted
totals; only `variant_id` and `quantity` are trusted inputs. The module owns
`product_prices` (per-variant, per-tenant, optionally per-vendor base prices and
wholesale/member tiers) and exposes resolver services consumed internally plus a
read-only public quote-preview endpoint.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `auth:admin-api` | Cross-tenant oversight only; no direct price writes (moderation via platform administration) |
| Tenant Admin | `auth:tenant-api` | Set base/wholesale/member prices on own tenant catalog; manage price lists scoped to own tenant |
| Vendor Admin | `auth:vendor-api` | Set prices on own variants per approved tenant workspace (dual-scoped: vendor_id + tenant_id) |
| Customer / Guest | `auth:user-api` / public | Read resolved display prices; request quote previews within one tenant's published catalog |

## User Stories

- As a **tenant admin**, I want to set regular, wholesale, and member tier prices
  on variants in my own tenant so that different buyer segments see different
  prices.
- As a **vendor admin**, I want to price my variants per tenant workspace so I
  can compete differently in each marketplace; another vendor's variant returns
  404, never 403.
- As a **buyer**, I want the cart total to equal what checkout charges me, so
  there are no surprises — order snapshots equal the last cart resolution at
  placement time.
- As a **tenant admin**, I want resolution-order guarantees (flash sale beats
  price list beats regular) so promotions behave predictably.
- As a **platform consumer** (Cart/Order/Checkout services), I want a single
  deterministic `PriceResolver` interface so totals are never computed in two
  places.

## Functional Requirements

### Price Resolution Pipeline

**REQ-017-001**: The module provides a `PriceResolverInterface` with two entry
points: `forDisplay(PriceContext)` (catalog display — base + price-list +
active flash sale only, cacheable) and `forCart(PriceContext)` (full pipeline
including promotion, coupon, tax — never cached, recalculated on every cart
mutation).
- Acceptance: A property-based test over the pipeline ordering asserts that, for
  the same context, `flash-sale < price-list < regular` and that every quote
  carries `source` metadata naming which rule won.

**REQ-017-002**: The full 6-stage pipeline executes in fixed order:
(1) validate tenant + vendor visibility, (2) resolve base variant price or
active price-list override, (3) apply active flash-sale override when eligible,
(4) apply automatic promotion adjustments, (5) apply coupon discount after
eligibility checks, (6) calculate tax per tenant tax mode and tax class.
- Acceptance: Each stage produces a `PriceQuote` carrying cumulative
  `gross_amount`, `discount_amount`, `tax_amount`, and `source` metadata.

**REQ-017-003**: Stages 3–5 query the FlashSale, Promotion, and Coupon models
directly (cross-module Eloquent) within the Pricing service layer. When those
modules later ship dedicated resolver services, Pricing will refactor to depend
on those contracts — flagged as a known rework seam.
- Acceptance: A `@todo refactor` marker links the cross-module query points.

### Price Storage

**REQ-017-004**: The `product_prices` table stores per-variant base and tier
prices, scoped by `(tenant_id, vendor_id?, type, min_quantity, validity window)`.
- Acceptance: `type` is stored as `unsigned TINYINT` (not string enum) with a
  `ProductPriceType` enum class (`REGULAR=1, WHOLESALE=2, MEMBER=3`).
  `vendor_id` is nullable — null for tenant prices, set for vendor prices.

**REQ-017-005**: Tenant admin prices have `vendor_id = null`. Vendor admin
prices carry `vendor_id` and every vendor-surface query is dual-scoped
(`vendor_id = auth.vendor_id AND tenant_id = current workspace`).
- Acceptance: A vendor admin requesting another vendor's price row gets 404.

### Immutability

**REQ-017-006**: At order placement, the resolved `PriceQuote` per line is
copied into an immutable order-item snapshot (`unit_price`, `tax_amount`,
`discount_amount`). Pricing exposes a `snapshot()` method on `PriceQuote` that
returns the array shape Cart/Order will persist.
- Acceptance: Later catalog price changes never retroactively alter a placed
  order's stored snapshot.

### Quote Preview Endpoint

**REQ-017-007**: A public, tenant-scoped endpoint
`GET /api/user/v1/products/{id}/price-quote?quantity=N` returns the resolved
display quote for a published product.
- Acceptance: Unpublished variants return 404; quantity and variant id are the
  only trusted client inputs.

## Success Criteria

- One `PriceResolverInterface` is the only place prices are computed; no other
  module re-implements base/discount/tax math.
- A cart total computed via `forCart` at placement time equals the snapshot
  stored on the order item, byte-for-byte on the money fields.
- Two tenants sharing the same SKU see independent prices — `product_prices`
  rows are `(variant, tenant[, vendor])` scoped.
- A vendor admin cannot read or write another vendor's price rows (404).
- All money fields are `DECIMAL(10,2)`; no float arithmetic — bcmath only.
- Property-based tests cover pipeline ordering across the 6 stages.

## Tenant Isolation Rules

- All `product_prices` rows carry `tenant_id` from resolved context, never from
  the request body on scoped guards.
- A wrong-tenant `product_prices` request returns **404, not 403**.
- Vendor-surface queries are dual-scoped: `vendor_id = auth.vendor_id AND
  tenant_id = current workspace`, with the `tenant_vendors` link `approved`.
- FlashSale, Promotion, Coupon, PriceList, Tax resolution is filtered by the
  same `tenant_id` as the variant — no cross-tenant discount leakage.
- Per-tenant unique key on `(variant_id, tenant_id, vendor_id, type,
  min_quantity)` prevents duplicate tier rows within one tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ProductPrice` | Per-variant base/wholesale/member tier price row | Yes (+ optional vendor) |
| `PriceContext` | Value object: tenant, user, vendor, channel, currency, date, quantity, optional coupon code | n/a (value object) |
| `PriceQuote` | Value object: gross, discount, tax, subtotal, currency, source metadata | n/a (value object) |
| `Money` | Decimal-safe amount + currency value object | n/a (value object) |
| `ProductPriceType` | Enum: REGULAR, WHOLESALE, MEMBER (tinyInteger-backed) | n/a (enum) |
| `PriceResolver` | Service: executes the 6-stage pipeline | n/a (service) |

## Edge Cases

- Mid-checkout flash-sale expiry: `forCart` re-resolves at placement and the
  new quote surfaces the change explicitly (no silent charge difference).
- Coupon + flash-sale stacking: governed by an explicit stacking matrix — a
  coupon whose `is_stackable` is false suppresses and is suppressed by other
  discounts; otherwise discounts compound in pipeline order.
- Timezone edges on `start_at`/`end_at` windows: compared in the tenant's
  configured timezone (`tenants.timezone`), stored as UTC timestamps.
- Negative price after stacked discounts: clamped to zero; the `source`
  metadata records the clamp.
- Price-list activation mid-session: cache invalidation keyed on
  tenant/currency/segment/promotion; `forDisplay` is cacheable, `forCart` is not.
- Vendor admin on a tenant where `tenant_vendors.approved = false`: 404 on all
  price writes.

## Assumptions

- `Tax` and `Currency` modules ship working `TaxService` / `CurrencyService`
  (verified — both exist with Contracts + Services).
- FlashSale, Promotion, Coupon, PriceList expose only Models today (no
  Services); Pricing reads them cross-module per Decision #1.
- The `ProductVariant` model carries `price`, `compare_at_price`, `cost_price`
  decimal fields used as the base price source.
- Tenant tax mode (`tax_mode`: inclusive/exclusive) is resolved via
  `TaxService`; Pricing does not re-implement tax math.
- Money is `DECIMAL(10,2)`; bcmath is used for all arithmetic — no floats.
- `VendorAdmin` guard (`vendor-api`) and `tenant_vendors` pivot exist
  (verified — VendorAdmin module is active).

## Dependencies

- **Requires**: `Product` (variant), `Tenant`, `Tax`, `Currency`,
  `PriceList`, `FlashSale`, `Promotion`, `Coupon` (model reads),
  `VendorAdmin` (vendor guard).
- **Enables**: `Cart` (cart-line resolution), `Order` (checkout freeze +
  snapshot), `Commission` (gross_amount input), Storefront (display price).

## Out of Scope

- Commission calculation itself (Pricing only exposes the gross input;
  Commission module owns the rate × gross math).
- Tax rule administration (owned by Tax module).
- Currency conversion rate administration (owned by Currency module).
- MAP floor/ceiling enforcement on vendor prices (deferred — Open Decision #1
  in pricing.md).
- Tax-inclusive vs exclusive *display formatting* (presentation-layer concern,
  resolved in the Storefront/Tax UI — Pricing returns the resolved numbers).

## Decisions (locked)

1. **Scope**: Full 6-stage pipeline implemented now, reading FlashSale /
   Promotion / Coupon / PriceList models directly cross-module. Rework seam
   flagged for when those modules ship dedicated resolver services.
2. **Spec home**: `specs/017-pricing/` — pricing is cross-cutting and not owned
   by any single roadmap phase.
3. **Migration**: Rewrite `2026_06_20_070000_create_product_prices_table.php`
   in place — `type` becomes `unsigned TINYINT` + a `ProductPriceType` enum
   class (standard int-backed enum pattern). No production data exists.
4. **Vendor scope**: Add nullable `vendor_id` FK to `product_prices`. Tenant
   prices: `vendor_id` null. Vendor prices: `vendor_id` set, queries
   dual-scoped per constitution Principle IV.

## Clarifications

### Session 2026-07-03

- Q: Pipeline scope given missing sibling resolver services? → A: Full
  pipeline, read models directly cross-module.
- Q: Where should the Pricing spec live? → A: New `specs/017-pricing/`.
- Q: How to handle the existing string-enum migration? → A: Rewrite in place
  (tinyInteger + enum class).
- Q: Vendor dual-scoping on product_prices? → A: Add nullable `vendor_id`,
  dual-scope vendor-surface queries.
