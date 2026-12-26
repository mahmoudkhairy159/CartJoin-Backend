# Implementation Plan: OrderReturn Module — Implementation

**Branch**: `053-order-return` | **Date**: 2026-08-04 (rebuilt) | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/053-order-return/spec.md`

## Summary

OrderReturn has models/filters/migrations and nothing else. This plan builds
the full stack against dependencies that are now real code, not specs:
eligibility (delivery date from Shipping + window + returnable flag + unit
guard), an audited status state machine, vendor-scoped advisory inspection,
restocking through a new `InventoryServiceInterface::restock()`, and refund
triggering that delegates every money decision to `Refund`'s already-built
allocation engine.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 — no change.

**Primary Dependencies**: no new composer package. Constructor-injects
`Modules\Inventory\App\Contracts\InventoryServiceInterface`,
`Modules\Refund\App\Contracts\RefundServiceInterface` and
`Modules\Order\App\Contracts\OrderServiceInterface` — **all three are bound,
implemented code today**, so the 2026-07-10 lazy-port/`FeatureUnavailableException`
treatment of Refund is removed.

**Storage**: MySQL/MariaDB. Four migrations:
1. edit `create_return_requests` in place — tinyint enums + audit columns;
2. edit `create_return_items` in place — tinyint enums + inspection columns;
3. new `create_return_status_history`;
4. new `add_is_returnable_to_products`.
Editing the module's own unshipped create-migrations in place follows the
precedent set by `8ef62df` for `refunds.status`.

**Testing**: PHPUnit feature tests under `Modules/OrderReturn/tests/Feature`,
registered as a new suite in `phpunit.xml`. Service-level assertions plus HTTP
guard/permission checks, mirroring `Modules/Refund/tests`.

**Target Platform**: existing Laravel API, all four guards.

**Performance Goals**: none beyond reusing Inventory's atomic single-statement
balance update and Refund's single allocation pass.

**Original MVP constraints**: vendor actions never write `ReturnRequest.status`.
For the later opt-in exchange workflow, see [REQ-053-014](spec.md#like-for-like-exchanges).

**Scale/Scope**: 4 backed enums, 2 services, 2 repositories, 4 controllers,
~9 form requests, ~12 resources, 3 ACL configs, 2 lang files, 5 test classes,
plus two small cross-module additions (Inventory `restock()`, Refund
interface promotion).

## Constitution Check

*GATE: passed before Phase 0 and re-checked after design.*

- **I (Tenant Isolation)** — every table carries or inherits `tenant_id`; vendor scoping reuses the `product_id → vendor_id` subquery hop; cross-scope reads 404.
- **II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout; both consumed interfaces are real bindings, injected normally.
- **III (Convention Over Invention)** — int-backed enums with the standard helper set; `BaseFormRequest` (which owns the mandatory `failedValidation()` override); `CustomBaseRepository`; `ApiResponseTrait`; `{Entity}Resource`/`{Entity}Collection` per surface.
- **IV (Layered Guards and RBAC)** — `config/acl.php`, `tenant_acl.php`, `vendor_acl.php` merged in the provider; `auth:<guard>` + `permission:`/`tenantPermission:`/`vendorPermission:` per action; `ResolveVendorTenantMiddleware` mounted on the vendor prefix.
- **V (Migration Discipline)** — every migration has a working `down()`; the cross-module `products.is_returnable` addition drops cleanly.
- **VI (API Surface Consistency)** — `api/{admin,tenant,vendor,user}/v1/returns…`, route names `<surface>-api.returns.<action>`.
- **VII (Observability and Testability)** — `return_status_history` for transitions, `Log::critical` on the post-dispatch cascade, feature tests from day one.

**Cross-module writes justified**: this feature adds a method to Inventory and
a column to `products`. Both are deliberate and both follow existing
precedent (Refund added `refunded_amount`/`refunded_qty` to `order_items` and
`refunded_total` to `orders`). The alternative — OrderReturn writing
`inventory_movements` itself, or storing returnability in its own side table
keyed by product — duplicates ownership of data another module owns, which
Principle II forbids.

## Project Structure

### Documentation (this feature)

```text
specs/053-order-return/
├── spec.md, plan.md, research.md, data-model.md, quickstart.md, tasks.md
├── contracts/api-contracts.md
└── checklists/requirements.md
```

### Source Code (repository root)

```text
Modules/OrderReturn/App/
├── Enums/{ReturnStatus,ReturnItemCondition,ReturnRefundMethod,VendorReturnRecommendation}.php
├── Contracts/{ReturnServiceInterface,ReturnPolicyServiceInterface}.php
├── Exceptions/{ReturnIneligibleException,InvalidReturnStatusTransitionException}.php
├── Models/{ReturnRequest,ReturnItem,ReturnShipment,ReturnStatusHistory}.php
├── Repositories/{ReturnRequestRepository,ReturnItemRepository}.php
├── Services/{ReturnPolicyService,ReturnService}.php
├── Filters/ (existing three + ReturnStatusHistory none)
├── Http/
│   ├── Controllers/{Admin,Tenant,Vendor,User}/OrderReturnController.php
│   ├── Requests/{Tenant,User,Vendor}/OrderReturn/*.php
│   └── Resources/{Admin,Tenant,Vendor,User}/OrderReturn/*.php
└── Providers/OrderReturnServiceProvider.php, RouteServiceProvider.php

Modules/OrderReturn/{config/{config,acl,tenant_acl,vendor_acl}.php, lang/{en,ar}/app.php,
                     routes/*.php, Database/migrations/*, tests/Feature/*}

Modules/Inventory/App/{Contracts/InventoryServiceInterface.php, Services/InventoryService.php}  # + restock()
Modules/Refund/App/Contracts/RefundServiceInterface.php                                         # + refundableBalanceForLines()
phpunit.xml                                                                                     # + OrderReturn suite
```

**Structure Decision**: no new module, no new package, two surgical
cross-module additions, and one new table (`return_status_history`) that
mirrors `refund_status_history` field for field.

## Complexity Tracking

*No Constitution Check violations requiring justification. The two
cross-module additions are covered above under Principle II.*
