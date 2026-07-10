# Implementation Plan: Cart Module — Compliance Audit

**Branch**: `045-cart-audit` | **Date**: 2026-07-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/045-cart-audit/spec.md`

## Summary

Cart is a mature, fully-implemented checkout entry point with correct
server-authoritative pricing, transaction-safe cart creation, and well-layered
lazy Coupon/Shipping contracts. Five defects surfaced: (1) 4 of Cart's 7
controller actions let a missing tenant header raise an uncaught `TypeError`
(raw 500), (2) no verification that an added/priced variant's product belongs
to the cart's own tenant — the identical bug shape already fixed for sibling
`Wishlist` in `044-wishlist-audit`, (3) the module's own documented
"block checkout on insufficient stock" rule has no actual enforcement point,
(4) a declared `cart.max_items` config is never read or enforced, and (5) 3
Provider files are missing `declare(strict_types=1);`. No schema change is
required.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency. Reuses `Modules\Inventory\App\Contracts\InventoryServiceInterface::getBalance()` (already injected into `CartService`) for REQ-045-003.

**Storage**: MySQL/MariaDB. No new migration — all five fixes are service/controller/model-layer logic changes against existing columns (`carts.tenant_id`, `cart_items.tenant_id`, `products.tenant_id` via the `variant.product` relation) and existing config (`cart.max_items`).

**Testing**: PHPUnit feature tests under `Modules/Cart/tests/Feature`, to be registered in `phpunit.xml` (confirmed absent via `grep -n "Cart" phpunit.xml` — no match; module currently has zero test coverage).

**Target Platform**: Existing Laravel API, User guard only (`auth:user-api`) — no Admin/Tenant/Vendor surface exists or is in scope (Phase 2 abandoned-cart report per docs).

**Performance Goals**: None targeted by this plan; existing eager-loading (`items.variant.product`, `items.variant.image`, `currency`) is already correct and untouched.

**Constraints**: Zero behavior regression to the already-correct server-side pricing recalculation, lazy expiry-reset, coupon/shipping lazy-port resolution, and quantity-clamp-on-positive-stock flows.

**Scale/Scope**: Single module, 5 requirements (3 High, 2 Medium), 0 new migrations, 0 new config files (reuses the existing but currently-dead `cart.max_items` key).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-045-002 directly closes a High-severity gap (a cross-tenant product can enter a cart, get priced, and approach checkout unvalidated); this plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle (I) are rejected. REQ-045-001's uniform-422-on-missing-tenant-header behavior reinforces the same principle's clean-failure posture across all 7 actions, not just 3.
- **Principle II (Module-First Architecture)** — PASS; no layering change. The `CouponEligibilityInterface`/`ShippingEstimatorInterface` lazy-port pattern stays untouched; REQ-045-003 reuses the already-injected `InventoryServiceInterface`, no new cross-module coupling introduced.
- **Principle III (Convention Over Invention)** — REQ-045-001 and REQ-045-002 both reuse `Wishlist`'s already-established fix shape verbatim (from `044-wishlist-audit`) rather than inventing new patterns; REQ-045-004 reuses Wishlist's enforced-cap convention.
- **Principle IV (Layered Guards and RBAC)** — PASS; User guard only, no permission-key requirement for user-owned resources (consistent with sibling `Wishlist`). No Admin/Tenant/Vendor surface is in scope, per the spec's Out of Scope section.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes, only response-status/behavior fixes on existing routes.
- **Principle VII (Observability and Testability)** — All five requirements get feature-test coverage; this plan adds the first tests for a module that currently has none.

No violations requiring Complexity Tracking justification — REQ-045-002 (High, Principle I) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/045-cart-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Cart/
├── App/
│   ├── Http/
│   │   └── Controllers/User/CartController.php   # MODIFIED — null-tenant-id guard on store/applyCoupon/removeCoupon/shippingEstimate (REQ-045-001)
│   ├── Services/
│   │   └── CartService.php                         # MODIFIED — cross-tenant variant check in addItem() (REQ-045-002); insufficient-stock detection surfaced for validate() (REQ-045-003); max_items enforcement in addItem() (REQ-045-004)
│   ├── Models/
│   │   └── CartItem.php                             # MODIFIED — isAvailable()/issues() extended to check variant.product.tenant_id (REQ-045-002) and stock (REQ-045-003)
│   ├── Exceptions/
│   │   └── CartItemNotFoundException.php            # REUSED — thrown for the cross-tenant-variant 404 case too (REQ-045-002)
│   └── Providers/
│       ├── CartServiceProvider.php                  # MODIFIED — add declare(strict_types=1); (REQ-045-005)
│       ├── RouteServiceProvider.php                 # MODIFIED — add declare(strict_types=1); (REQ-045-005)
│       └── EventServiceProvider.php                 # MODIFIED — add declare(strict_types=1); (REQ-045-005)
└── tests/Feature/   # NEW — CartControllerTest, CartTenantIsolationTest, CartStockIntegrityTest
```

**Structure Decision**: No new files or migrations. All changes are targeted
edits to the existing controller, service, and model, plus 3 one-line
`declare(strict_types=1);` additions. New PHPUnit feature tests are added
under a new `tests/Feature/` directory (must be added to `phpunit.xml`'s
testsuites — confirmed not currently present — during `/speckit.tasks`).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-045-002 resolves the one NON-NEGOTIABLE Principle I gate concern.*
