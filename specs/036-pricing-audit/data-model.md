# Phase 1 Data Model: Pricing Module — Compliance Audit

## Schema Change

None in this plan. REQ-036-006 governs future migrations only (no retroactive rewrite of `product_prices`).

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| ProductPrice | `product_prices` | `tenant_id`, `vendor_id`, `product_variant_id`, price/tier fields | Yes (dual where vendor-linked) |

## New Code-Level Components (not schema)

| Class | Purpose |
|---|---|
| `Modules/Pricing/App/Contracts/CouponPriceResolverInterface.php` | Contract for reading coupon-eligibility/discount data, bound to `Modules\Coupon`'s concrete implementation |
| `Modules/Pricing/App/Contracts/PromotionPriceResolverInterface.php` | Same for Promotion |
| `Modules/Pricing/App/Contracts/PriceListResolverInterface.php` | Same for PriceList |
| `Modules/Pricing/App/Http/Middleware/ResolveVendorTenantMiddleware.php` | Reads `X-Tenant-ID`, validates approved `tenant_vendors` row; merges resolved `tenant_id` into the request |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `CouponStage.php`, `PromotionStage.php`, `BasePriceStage.php` | `use Modules\{Coupon,Promotion,PriceList}\App\Models\*` directly | Depend on the corresponding `*ResolverInterface`, bound in `PricingServiceProvider` |
| `ProductPriceService` | Uses `App\Traits\ResolvesTenantContext::resolvedTenantId()` for vendor context (broken); has a dead `currentGuardIsAdmin()` branch | Resolves vendor tenant via the new middleware; dead branch removed |
| `ProductPriceFilter` | `activeOnly()` method, never matched by the `active` request key | Renamed/aliased to `active()` so the filter actually applies |
| `ProductPriceType` enum | Only `values()`/`labels()`/`label()` | Adds `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName` |
| `documentation/dependency-map.md` | Diagram/table disagree, both omit some real dependencies | Both list `Product, Coupon, FlashSale, Promotion, PriceList, Tax` consistently |

## State Transitions

None — no new lifecycle states; this is a dependency-direction and resolution-logic fix.
