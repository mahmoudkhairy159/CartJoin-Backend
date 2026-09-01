# Implementation Plan: Pricing Module

**Branch**: `017-pricing` | **Date**: 2026-07-03 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/017-pricing/spec.md`

## Summary

The Pricing module becomes the platform's single server-side choke point for
resolving what a variant costs. It implements a deterministic 6-stage
`PriceResolver` pipeline (tenant/vendor validation → base/price-list → flash
sale → promotion → coupon → tax) producing immutable `PriceQuote` value objects
that Cart/Order snapshot at placement. It owns the `product_prices` table
(per-variant, per-tenant, optionally per-vendor tier prices), a tinyInteger-backed
`ProductPriceType` enum, full CRUD on tenant/vendor surfaces, and a public
quote-preview endpoint. Per Decision #1, stages 3–6 read the FlashSale,
Promotion, Coupon, PriceList, Tax, and Currency models directly cross-module —
flagged as a rework seam when those modules ship dedicated resolver services.

## Technical Context

**Language/Version**: PHP 8.2+
**Primary Dependencies**: Laravel 12, `nwidart/laravel-modules`,
`prettus/l5-repository`, `tucker-eric/eloquentfilter`, `php-open-source-saver/jwt-auth`,
bcmath (PHP ext). Reads: `Product\ProductVariant`, `PriceList\PriceList(Item)`,
`FlashSale\FlashSale(Product)`, `Promotion\Promotion(Rule\Reward)`,
`Coupon\Coupon`, `Tax\Tax`, `Currency\Currency`, `Tenant\Tenant`,
`Vendor\Vendor`, `VendorAdmin\VendorAdmin`.
**Storage**: MySQL (single shared DB). `product_prices` table (rewrite of
`2026_06_20_070000`). No new table; price-change audit is deferred to AuditLog.
**Testing**: PHPUnit (`php artisan test`), SQLite in-memory. Test dirs
`Modules/Pricing/tests/{Unit,Feature}`.
**Target Platform**: Laravel Octane API server (stateless).
**Project Type**: API service module (modular monolith).
**Performance Goals**: `forDisplay` cached < 50 ms p95; `forCart` < 100 ms p95
for a 10-line cart.
**Constraints**: All money math via bcmath — no floats. `forCart` never cached
and never trusts client totals. Tenant isolation absolute (404 on wrong tenant,
never 403).
**Scale/Scope**: 1 enum, 1 model, 1 repository, 1 price-service + 1 resolver
service + 5 stage helpers, 3 controllers (Tenant CRUD + Vendor CRUD + User
quote), ~6 form requests, ~5 resources, 1 migration rewrite, lang files
(en/ar), config (acl/tenant_acl/vendor_acl).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|---|---|---|
| **I. Tenant isolation absolute** | ✅ PASS | `tenant_id` stamped from guard context, never request body (scoped guards). All `product_prices` queries scoped by `tenant_id`. Vendor-surface dual-scoped (`vendor_id` + `tenant_id`). Wrong-tenant returns 404. Unique key per `(variant_id, tenant_id, vendor_id, type, min_quantity)`. |
| **II. Module-first architecture** | ✅ PASS | All code under `Modules/Pricing/`. Layering `Controller → ServiceInterface → Service → Repository → Model`. Interface bound in `PricingServiceProvider`. Repository extends `CustomBaseRepository` (Prettus). |
| **III. Convention over invention** | ✅ PASS | Uses `ApiResponseTrait`, `BaseFormRequest`, eloquentfilter, API resources in `resources/{Admin,Tenant,Api}/<Entity>/`. Enum as tinyInteger + class (standard int-backed enum pattern). |
| **IV. Layered guards + RBAC** | ✅ PASS | Four guards wired. Ships `config/acl.php`, `config/tenant_acl.php`, `config/vendor_acl.php`. Vendor surface dual-scoped via `tenant_vendors.approved`. `permission:` / `tenantPermission:` middleware on routes. |
| **V. Migration discipline** | ✅ PASS | Rewrites `2026_06_20_070000` in place (Decision #3) — module pre-release, no data. `down()` reverses. Additive tenant_id FK pattern preserved. |
| **VI. API surface consistency** | ✅ PASS | `api/{admin,tenant,vendor,user}/v1/...`. Route names `<surface>-api.pricing.<action>`. |
| **VII. Observability + testability** | ✅ PASS | Property-based pipeline ordering test + feature tests per surface. Exports queued when added (inherited from `BaseService`). |

No violations. No complexity tracking entries.

## Project Structure

### Documentation (this feature)

```text
specs/017-pricing/
├── plan.md              # this file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output
├── quickstart.md        # Phase 1 output
├── contracts/
│   └── api-contracts.md # Phase 1 output
└── tasks.md             # Phase 2 output (/speckit.tasks)
```

### Source Code (repository root)

```text
Modules/Pricing/
├── App/
│   ├── Contracts/
│   │   ├── ProductPriceServiceInterface.php   # CRUD on product_prices
│   │   └── PriceResolverInterface.php         # pipeline entry: forDisplay / forCart
│   ├── Enums/
│   │   └── ProductPriceType.php               # REGULAR=1, WHOLESALE=2, MEMBER=3
│   ├── DTOs/
│   │   ├── Money.php                          # value object (amount + currency, bcmath)
│   │   ├── PriceContext.php                   # tenant/user/vendor/channel/currency/date/qty/coupon
│   │   └── PriceQuote.php                     # gross/discount/tax/subtotal/source/snapshot()
│   ├── Filters/
│   │   └── ProductPriceFilter.php             # exists — extend with vendorId, activeOnly
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Tenant/ProductPriceController.php   # tenant CRUD (extends BaseController)
│   │   │   ├── Vendor/ProductPriceController.php   # vendor CRUD (dual-scoped)
│   │   │   └── User/PriceQuoteController.php       # public GET price-quote
│   │   └── Requests/
│   │       ├── Tenant/ProductPrice/{Store,Update,Index}ProductPriceRequest.php
│   │       └── Vendor/ProductPrice/{Store,Update,Index}ProductPriceRequest.php
│   ├── Models/
│   │   └── ProductPrice.php                   # exists — extend fillable, casts, relations
│   ├── Providers/
│   │   ├── PricingServiceProvider.php         # binds interfaces → services
│   │   ├── RouteServiceProvider.php           # exists
│   │   └── EventServiceProvider.php           # exists
│   ├── Repositories/
│   │   └── ProductPriceRepository.php
│   ├── Resources/
│   │   ├── Tenant/ProductPrice/{ProductPriceResource,ProductPriceCollection}.php
│   │   ├── Vendor/ProductPrice/{ProductPriceResource,ProductPriceCollection}.php
│   │   └── User/PriceQuote/{PriceQuoteResource}.php
│   ├── Services/
│   │   ├── ProductPriceService.php            # CRUD (extends BaseService)
│   │   ├── PriceResolver.php                  # pipeline orchestrator
│   │   └── Stages/
│   │       ├── BasePriceStage.php             # stage 2: variant base / price-list
│   │       ├── FlashSaleStage.php             # stage 3: cross-module FlashSale query
│   │       ├── PromotionStage.php             # stage 4: cross-module Promotion query
│   │       ├── CouponStage.php                # stage 5: cross-module Coupon query
│   │       └── TaxStage.php                   # stage 6: cross-module Tax query
│   └── Traits/
│       └── ResolvesTenantContext.php          # shared guard → tenant_id / vendor_id helpers
├── Database/
│   ├── migrations/
│   │   └── 2026_06_20_070000_create_product_prices_table.php  # rewritten in place
│   └── Seeders/
│       └── PricingDatabaseSeeder.php          # exists
├── config/
│   ├── config.php
│   ├── acl.php                                # admin permission keys (none for Pricing — admin has no writes)
│   ├── tenant_acl.php                         # tenant-admin permission keys
│   └── vendor_acl.php                         # vendor-admin permission keys (dual-scoped)
├── lang/{en,ar}/
│   └── app.php                                # pricing labels + ProductPriceType labels
└── routes/
    ├── admin-api.php   # empty (admin has no Pricing writes)
    ├── tenant-api.php  # tenant-admin CRUD
    ├── vendor-api.php  # vendor-admin CRUD (dual-scoped)
    ├── user-api.php    # public quote preview
    └── web.php
```

**Structure Decision**: Single-module web service. Mirrors `TenantAdmin` /
`Tax` layering exactly, extended with a `Services/Stages/` subdirectory for the
6-stage pipeline (justified: each stage owns its cross-module queries and is
independently testable). DTOs live under `App/DTOs/` per the project layout in
`.specify/memory/project.md`.

## Constitution Check (post-design)

*GATE: Re-check after Phase 1 design.*

- **Principle I re-verified**: `PriceResolver` receives `tenant_id` only via
  `PriceContext`, built from guard context in the controller — never from the
  client. Cross-module FlashSale/Promotion/Coupon/PriceList/Tax queries are all
  filtered by the same `tenant_id`. No cross-tenant discount leakage.
- **Principle IV re-verified**: Vendor surface stamps `vendor_id` from the
  `vendor-api` guard; `ProductPriceService` strips any client-supplied
  `vendor_id` and `tenant_id` on scoped guards (same pattern as `TaxService`).
- **Decision #1 rework seam documented**: each Stage class carries a
  `@todo refactor when <Module> ships <Module>ResolverInterface` marker.
- No new violations introduced.

## Phases

### Phase 0: Research → `research.md`

Resolved unknowns: bcmath strategy, currency resolution source, tax inclusive
vs exclusive handling, stacking matrix, cache key shape, cross-module query
patterns, immutability of `PriceQuote`.

### Phase 1: Design → `data-model.md`, `contracts/api-contracts.md`, `quickstart.md`

Entities: `ProductPrice` (+ rewrite diff), `Money`, `PriceContext`, `PriceQuote`,
`ProductPriceType`. Public/internal contract: `PriceResolverInterface`,
`ProductPriceServiceInterface`, HTTP endpoints per surface.

### Phase 2: Tasks → `tasks.md` (produced by `/speckit.tasks`)
