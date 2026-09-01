# Tasks — Pricing Module (Feature 017)

Ordered, atomic, commit-sized. Each task is independently verifiable.

## Phase A — Foundation

- [ ] T1. Rewrite `2026_06_20_070000_create_product_prices_table.php` migration:
  type→unsignedTinyInteger, default 1; add nullable vendor_id FK; composite
  unique index. Decision #3, #4.
- [ ] T2. Create `App/Enums/ProductPriceType.php` (REGULAR=1, WHOLESALE=2,
  MEMBER=3) with label()/values()/labels() — standard int-backed enum pattern.
- [ ] T3. Extend `App/Models/ProductPrice.php`: vendor_id fillable, type cast
  to ProductPriceType::class, variant()/vendor() relations.
- [ ] T4. Create DTOs: `App/DTOs/Money.php`, `PriceContext.php`,
  `PriceQuote.php` (bcmath, readonly, snapshot()).

## Phase B — Resolver pipeline

- [ ] T5. Create `App/Contracts/PriceResolverInterface.php`,
  `App/Services/Stages/PriceStage.php` (internal contract).
- [ ] T6. Create stage `BasePriceStage` (variant base + price-list override).
- [ ] T7. Create stage `FlashSaleStage` (cross-module FlashSale query).
- [ ] T8. Create stage `PromotionStage` (cross-module Promotion query).
- [ ] T9. Create stage `CouponStage` (cross-module Coupon query).
- [ ] T10. Create stage `TaxStage` (cross-module Tax query; inclusive/exclusive).
- [ ] T11. Create `App/Services/PriceResolver.php` (forDisplay stages 1-3,
  forCart full pipeline, cache for display).

## Phase C — CRUD

- [ ] T12. Extend `App/Filters/ProductPriceFilter.php` (vendorId, activeOnly,
  type as int).
- [ ] T13. Create `App/Repositories/ProductPriceRepository.php`.
- [ ] T14. Create `App/Contracts/ProductPriceServiceInterface.php`.
- [ ] T15. Create `App/Services/ProductPriceService.php` (tenant stamp,
  vendor dual-scope, mirrors TaxService).
- [ ] T16. Create `App/Traits/ResolvesTenantContext.php` (shared guard helpers).

## Phase D — HTTP

- [ ] T17. Create Tenant FormRequests: Store/Update/Index under
  `App/Http/Requests/Tenant/ProductPrice/`.
- [ ] T18. Create Vendor FormRequests (same set).
- [ ] T19. Create Resources: Tenant/Vendor ProductPrice (+Collection),
  User PriceQuote.
- [ ] T20. Create `Tenant/ProductPriceController` (extends BaseController).
- [ ] T21. Create `Vendor/ProductPriceController` (dual-scoped).
- [ ] T22. Replace stub `User/PricingController` with `User/PriceQuoteController`
  (public quote preview).

## Phase E — Wiring

- [ ] T23. Wire `PricingServiceProvider` interface bindings.
- [ ] T24. Populate routes: tenant-api, vendor-api, user-api, admin-api (empty).
- [ ] T25. Create config: acl.php (empty), tenant_acl.php, vendor_acl.php.
- [ ] T26. Add lang/en + lang/ar app.php (labels, messages, type labels).
- [ ] T27. Update PricingDatabaseSeeder.

## Phase F — Verify

- [ ] T28. `php artisan migrate` clean; `./vendor/bin/pint`; spot-check.

## Phase G — Convergence

- [X] T029 Write the 6 validation scenario tests defined in quickstart.md (S1 pipeline ordering, S2 tenant isolation, S3 vendor dual-scope, S4 display vs cart quote, S5 snapshot immutability, S6 cache behavior) under `Modules/Pricing/tests/{Unit,Feature}/` per SC "property-based test", constitution VII (missing)
- [X] T030 Add display-cache invalidation to `ProductPriceService::createOne`/`updateOne`/`deleteOne` — `Cache::forget("price:display:{$tenantId}:{$variantId}:*")` (or tagged flush) on every product_prices write per research.md R5 and spec rule "invalidate on price-list, flash-sale, or promotion changes" (partial)
- [X] T031 Add a `PriceQuote::compare(self $other): array` method returning the diff between two quotes (gross/discount/tax/subtotal drift), and document the contract seam by which the Cart module surfaces mid-checkout price changes explicitly (no silent charge difference) per spec Edge Case "Mid-checkout flash-sale expiry" (partial)
