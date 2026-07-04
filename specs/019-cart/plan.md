# Implementation Plan: Cart Module (Feature 019)

**Branch**: `019-cart` | **Date**: 2026-07-04 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/019-cart/spec.md`

## Summary

A persistent, server-priced shopping cart per `(tenant, user)`. Buyers add
product variants, adjust quantities, and remove items; **every mutation
re-runs the Pricing module's `PriceResolverInterface::forCart()` pipeline**
so totals are always authoritative. Soft stock-clamping via
`InventoryServiceInterface::getBalance()`; cart expiry via a scheduled
`ExpireCartsJob`. Coupon and Shipping are consumed through lazy-resolved port
interfaces — Cart's item/total flows work fully today, and the coupon/shipping
endpoints return a clear `feature-unavailable` response until those modules
ship bindings. Follows the established `Controller → ServiceInterface →
Service → Repository → Model` layering and the FlashSale service-provider
pattern.

## Technical Context

**Language/Version**: PHP 8.2+ / Laravel 12 (modular monolith via
`nwidart/laravel-modules` ^12.0).

**Primary Dependencies**:
- `Modules\BaseModule` (BaseService, CustomBaseRepository, BaseFormRequest,
  BaseController, BaseServiceInterface).
- `Modules\Pricing\App\Contracts\PriceResolverInterface` (IMPLEMENTED) —
  `forCart(PriceContext, int $variantId): PriceQuote` is the single
  server-side price source.
- `Modules\Inventory\App\Contracts\InventoryServiceInterface` (IMPLEMENTED) —
  `getBalance(int $variantId, int $tenantId, ?int $locationId): ?InventoryBalance`
  for soft stock clamping.
- `Modules\Product\App\Models\ProductVariant` — cart items reference variants.
- `Modules\Currency\App\Models\Currency` — `carts.currency_id` FK.
- Optional (lazy ports, scaffolded only): Coupon, Shipping.

**Storage**: single shared MySQL database (SQLite for tests). Existing
`carts` and `cart_items` migrations conform — **no schema change needed**.

**Testing**: PHPUnit via `php artisan test` (NOT Pest).

**Target Platform**: API-only (JWT guards); served via Laravel Octane.

**Project Type**: modular monolith web service.

**Performance Goals**: cart read < 200ms p95 with ≤ 20 line items; price
resolution batches one `forCart` call per distinct variant.

**Constraints**: stateless request handling (Octane-safe); tenant isolation
absolute; client-submitted totals ignored.

**Scale/Scope**: one feature module (`Modules/Cart`), 7 endpoints, 1 job,
2 models, 2 repositories, 1 service + 3 port contracts.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|---|---|---|
| **I. Tenant Isolation Is Non-Negotiable** | ✅ PASS | `tenant_id` from `X-Tenant-Id` header (resolved context), never body; wrong-tenant/buyer → 404; every query scoped by `tenant_id` + `user_id`. |
| **II. Module-First Architecture** | ✅ PASS | All code under `Modules/Cart/`; `Controller → ServiceInterface → Service → Repository → Model`; service bound in ServiceProvider. |
| **III. Convention Over Invention** | ✅ PASS | `ApiResponseTrait`, BaseFormRequest, API Resources, eloquentfilter, decimal-safe money via Pricing's `Money` DTO. |
| **IV. Layered Guards and RBAC** | ✅ PASS | `auth:user-api` on all routes; no admin/tenant/vendor surface (cart is buyer-private). No ACL keys needed — the only actor is the owning buyer. |
| **V. Migration Discipline** | ✅ PASS | Existing migrations are additive + reversible + module-scoped; no new migration required. |
| **VI. API Surface Consistency** | ✅ PASS | `api/user/v1/cart/...` prefix; double-dot route names `user-api.cart.*`. |
| **VII. Observability and Testability** | ✅ PASS | `ExpireCartsJob` registered in module schedule + documented; service methods are feature-testable through the guard middleware. |

No violations. No complexity-tracking entries required.

## Project Structure

### Documentation (this feature)

```text
specs/019-cart/
├── plan.md              # This file
├── research.md          # Phase 0 — design decisions R1–R10
├── data-model.md        # Phase 1 — verified carts/cart_items schema + relations
├── quickstart.md        # Phase 1 — validation scenarios
├── contracts/
│   └── api-contracts.md # Phase 1 — endpoints + port shapes + resource shapes
└── tasks.md             # Phase 2 — atomic task list (speckit-tasks)
```

### Source Code (repository root)

```text
Modules/Cart/
├── App/
│   ├── Contracts/
│   │   ├── CartServiceInterface.php         # EXTEND existing port with full surface
│   │   ├── CouponEligibilityInterface.php   # NEW lazy port (Coupon ships binding)
│   │   └── ShippingEstimatorInterface.php   # NEW lazy port (Shipping ships binding)
│   ├── DTOs/
│   │   └── CartValidationResult.php         # issues[] + readiness flag
│   ├── Exceptions/
│   │   ├── CartItemNotFoundException.php
│   │   └── FeatureUnavailableException.php
│   ├── Filters/
│   │   ├── CartFilter.php                   # EXISTS — verify tenantId/userId filters
│   │   └── CartItemFilter.php               # EXISTS — verify tenantId/cartId/variantId
│   ├── Http/
│   │   ├── Controllers/User/CartController.php   # REWRITE (7 actions)
│   │   └── Requests/User/Cart/
│   │       ├── StoreCartItemRequest.php
│   │       ├── UpdateCartItemRequest.php
│   │       ├── ApplyCouponRequest.php
│   │       └── ShippingEstimateRequest.php
│   ├── Jobs/
│   │   └── ExpireCartsJob.php
│   ├── Models/
│   │   ├── Cart.php                         # EXTEND: relations, scope, money casts
│   │   └── CartItem.php                     # EXTEND: variant relation, isAvailable()
│   ├── Providers/
│   │   ├── CartServiceProvider.php          # REWRITE (FlashSale-style) + schedule
│   │   ├── EventServiceProvider.php         # EXISTS
│   │   └── RouteServiceProvider.php         # verify user-api mapping
│   ├── Repositories/
│   │   ├── CartRepository.php               # NEW
│   │   └── CartItemRepository.php           # NEW
│   ├── Services/
│   │   └── CartService.php                  # NEW — implements CartServiceInterface
│   └── resources/User/Cart/
│       ├── CartResource.php
│       ├── CartItemResource.php
│       └── ShippingEstimateResource.php
├── config/
│   └── config.php                           # expiry_days, max_items, currency default
├── lang/{en,ar}/app.php                     # response messages
└── routes/user-api.php                      # REWRITE — 7 routes under v1 + auth:user-api
```

**Structure Decision**: Single-module web service. Cart is purely an
`api/user/v1` surface; admin/tenant/vendor route files are emptied of
scaffolding (kept as no-op stubs for the module generator).

## Complexity Tracking

No violations to justify. Table intentionally empty.
