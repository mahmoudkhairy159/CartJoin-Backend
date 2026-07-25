# Implementation Plan: PriceList Module — Implementation

**Branch**: `074-price-list` | **Date**: 2026-07-11 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/074-price-list/spec.md`

## Summary

PriceList's 4 models/migrations already match the doc's schema (aside from
one confirmed gap); this plan adds the full Controller→Service→Repository→
Contract stack across Admin/Tenant surfaces, a `min_quantity` column, and a
new `PriceListStage` in Pricing's real pipeline, positioned immediately
after `FlashSaleStage` per the doc's own numbered resolution order. This is
the final module in this rollout.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. One new migration: `price_list_items.min_quantity` (nullable, default `1`).

**Testing**: PHPUnit feature tests under `Modules/PriceList/tests/Feature` (registered in `phpunit.xml`), plus a Pricing-side regression test for the new stage.

**Target Platform**: Existing Laravel API — Admin/Tenant guards; User/Vendor confirmed correctly absent.

**Performance Goals**: None targeted beyond standard indexed lookups.

**Constraints**: An expired price list must never apply — checked at resolution time, not just cached. `min_quantity` must gate the override price per line. No response may ever reveal which list/group produced a price.

**Scale/Scope**: One new migration (one column). Full stack for PriceList's own 4 tables — one Contract, one Service, multiple Repositories, no new enums needed (schema uses simple booleans/dates, not a status machine), ACL configs for two guards, one new Pricing stage.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `user_groups`/`price_lists`/`price_list_items` are tenant-scoped via `tenant_id`, always resolved from context.
- **Principle II (Module-First Architecture)** — `PriceListStage` (in `Pricing`) consumes `PriceListServiceInterface::resolvePrice()` — a producer-owned contract, mirroring `GiftCardStage`'s (059)/`LoyaltyStage`'s (060) relationship to their own service interfaces, not a direct cross-module Model query.
- **Principle III (Convention Over Invention)** — No new enum required; `is_active`/`is_default` remain simple booleans per the existing schema convention.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering the doc's own listed 10 permission keys (`user_groups.*`, `price_lists.*`).
- **Principle V (Migration Discipline)** — The new `min_quantity` migration is additive with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant}/v1/...` prefixes.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including a Pricing-side regression test confirming `PriceListStage` doesn't break `FlashSaleStage`/`PromotionStage`/`CouponStage`/`TaxStage`/`GiftCardStage`/`LoyaltyStage`.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/074-price-list/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/PriceList/Database/migrations/
└── 2026_07_11_xxxxxx_add_min_quantity_to_price_list_items_table.php  # NEW

Modules/PriceList/App/
├── Contracts/
│   └── PriceListServiceInterface.php  # NEW — resolvePrice(), getGroupForUser(), createGroup(), addMembers(), syncPriceListItems()
├── Services/
│   └── PriceListService.php
├── Repositories/
│   ├── UserGroupRepository.php        # NEW — extends CustomBaseRepository
│   ├── PriceListRepository.php
│   └── PriceListItemRepository.php
├── Http/Controllers/
│   ├── Admin/UserGroupController.php
│   └── Tenant/{UserGroupController,PriceListController}.php
├── resources/{Admin,Tenant}/  # NEW — Resource
└── Providers/PriceListServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/PriceList/App/Http/Controllers/User/PriceListController.php  # REMOVED — out-of-scope stub

Modules/PriceList/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/PriceList/routes/{admin,tenant}-api.php  # MODIFIED — wire real routes
Modules/PriceList/routes/user-api.php             # MODIFIED — emptied (no User surface)
Modules/PriceList/routes/vendor-api.php            # UNCHANGED — confirmed correctly empty (Phase 2)

Modules/Pricing/App/Services/Stages/
└── PriceListStage.php  # NEW — positioned after FlashSaleStage, before PromotionStage

Modules/Pricing/App/Services/PriceResolver.php  # MODIFIED — inject and call PriceListStage in the pipeline

Modules/PriceList/tests/Feature/  # NEW — UserGroupTest, PriceListResolutionTest, MinQuantityTest, SegmentLeakageTest
Modules/Pricing/tests/Feature/
└── PriceListStageTest.php  # NEW
```

**Structure Decision**: One new migration (`min_quantity` column). Full
stack added within `Modules/PriceList`; one new stage file plus a small
pipeline-wiring change in `Modules/Pricing`. `Modules/PriceList/tests` must
be added to `phpunit.xml`'s testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
