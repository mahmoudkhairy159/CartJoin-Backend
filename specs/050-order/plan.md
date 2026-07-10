# Implementation Plan: Order Module — Implementation

**Branch**: `050-order` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/050-order/spec.md`

## Summary

Order is genuinely scaffold-only — migrations and models exist, but no
Service/Repository/Contract layer, no ACL, no working controllers on any
guard. This plan builds the full 8-step checkout orchestration
(`CheckoutServiceInterface`) atop already-real dependencies (`Cart`,
`Inventory`, `Shipping`) and a still-specced one (`Coupon`, gracefully
degraded when absent), a guarded status state machine
(`OrderServiceInterface`), vendor-scoped order-item visibility via join (no
new column, per Clarifications), PII-redacted Vendor resources, and a
consumer-owned `PaymentInitiatorInterface` port for `051-payment` to bind to
later.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency. Consumes `Modules\Cart\App\Contracts\CartServiceInterface`, `Modules\Inventory\App\Contracts\InventoryServiceInterface`, `Modules\Shipping\App\Contracts\{ShipmentServiceInterface,ShippingCalculatorServiceInterface}` (all already real code). `Modules\Coupon\App\Contracts\CouponPriceResolverInterface` is consumed lazily (per Cart's `FeatureUnavailableException` precedent) since Coupon (042) is specced but not yet implemented.

**Storage**: MySQL/MariaDB. **New migration required**: add a nullable `idempotency_key` (unique per `(tenant_id, idempotency_key)`) to `orders` for REQ-050-002. The core order tables otherwise already exist and match the doc exactly; a backed-enum cast changes no schema.

**Testing**: PHPUnit feature tests under `Modules/Order/tests/Feature`, to be registered in `phpunit.xml`. Checkout's atomicity/idempotency guarantees get dedicated concurrency-style tests.

**Target Platform**: Existing Laravel API, all four guards (Admin/Tenant/Vendor/User).

**Performance Goals**: Checkout's inventory-reservation step must remain a single atomic conditional UPDATE per line (per Inventory's already-correct `reserve()`), not a new locking scheme.

**Constraints**: Zero application code exists yet for this module — this is a from-scratch build, not a refactor. Order must never trust client-submitted totals (server recalculates in full at checkout, matching Cart's/Pricing's own established rule).

**Scale/Scope**: One new PHP-8.1 enum set (`OrderStatus`, `PaymentStatus`, `ShippingStatus`), a full Controller→Service→Repository→Contract stack across 4 guards, one new consumer-owned interface (`PaymentInitiatorInterface`), 0 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — All order tables already carry `tenant_id`; every Service method takes an explicit resolved `tenantId`, never derived from the request body. Vendor dual-scoping (REQ-050-004) reuses `047`/`049`'s established `ensureVendorOwnsOrderItems`/`ensureVendorApproved` pattern.
- **Principle II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout; `PaymentInitiatorInterface` is the consumer-owned port pattern already validated by Cart's `CouponEligibilityInterface`/`ShippingEstimatorInterface`.
- **Principle III (Convention Over Invention)** — New `OrderStatus`/`PaymentStatus`/`ShippingStatus` backed enums with the standard helper set, closing the doc-vs-convention gap noted in Compliance Gaps.
- **Principle IV (Layered Guards and RBAC)** — `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` all needed (currently absent) — no endpoint ships without both a guard and a permission check.
- **Principle V (Migration Discipline)** — One new additive migration (`idempotency_key` on `orders`) with a correct `down()`; existing migrations are unchanged and already reviewed by this spec's Problem/Current-State section.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor,user}/v1/orders...`, route names `<surface>-api.orders.<action>`.
- **Principle VII (Observability and Testability)** — This is a from-scratch module; full feature-test coverage from day one, with particular focus on checkout's idempotency (REQ-050-002) and atomicity (REQ-050-001) guarantees.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/050-order/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Order/Database/migrations/
└── YYYY_MM_DD_HHMMSS_add_idempotency_key_to_orders_table.php   # NEW — REQ-050-002

Modules/Order/App/
├── Enums/
│   ├── OrderStatus.php            # NEW — pending/confirmed/processing/shipped/delivered/cancelled/refund_requested/refunded
│   ├── PaymentStatus.php          # NEW — pending/paid/failed/refunded/partial_refund
│   └── ShippingStatus.php         # NEW — pending/processing/shipped/delivered/returned
├── Contracts/
│   ├── CheckoutServiceInterface.php     # NEW
│   ├── OrderServiceInterface.php        # NEW
│   └── PaymentInitiatorInterface.php    # NEW — consumer-owned port for 051-payment
├── DTOs/
│   └── CheckoutIdempotencyResult.php    # NEW
├── Exceptions/
│   ├── InvalidOrderStatusTransitionException.php   # NEW
│   └── CheckoutValidationException.php             # NEW
├── Services/
│   ├── CheckoutService.php        # NEW — 8-step orchestration
│   └── OrderService.php           # NEW — state machine, notes, export
├── Repositories/
│   ├── OrderRepository.php        # NEW
│   └── OrderItemRepository.php    # NEW
├── Http/
│   ├── Controllers/{Admin,Tenant,Vendor,User}/OrderController.php   # NEW (User's replaces the stub)
│   ├── Requests/{Tenant,User}/Order/*Request.php                    # NEW
│   └── Resources/{Admin,Tenant,Vendor,User}/Order/{OrderResource,OrderItemResource,OrderCollection}.php   # NEW — Vendor's redacts email/phone (REQ-050-006)
└── Providers/
    └── OrderServiceProvider.php   # MODIFIED — bind all new interfaces

Modules/Order/config/
├── acl.php          # NEW
├── tenant_acl.php    # NEW
└── vendor_acl.php    # NEW

Modules/Order/tests/Feature/   # NEW — CheckoutServiceTest, OrderStatusTransitionTest, VendorOrderScopingTest, OrderCancellationTest
```

**Structure Decision**: One additive migration for checkout idempotency (no
`vendor_id` denormalization, per Clarifications). Full new
Controller/Service/Repository/Contract stack across all four guards, three
new backed enums, and one new consumer-owned interface for the not-yet-built
Payment module.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
