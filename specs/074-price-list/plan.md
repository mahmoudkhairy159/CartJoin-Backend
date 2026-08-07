# Implementation Plan: PriceList Module — Implementation (Replanned 2026-08-07)

**Branch**: `074-price-list` | **Date**: 2026-08-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/074-price-list/spec.md`

## Summary

This plan REPLACES the 2026-07-11 draft. The draft proposed adding a new
`PriceListStage`; a live-code audit proved resolution **already** lives in
`BasePriceStage` via the existing `PriceListResolverInterface` (landed by
`036`). The real work is: (1) fix two documented bugs that make price-list
overrides never apply (the `currency`/`currency_id` SQL error and the
always-null `userGroupId`), (2) add `min_quantity` gating, (3) build the full
Admin/Tenant CRUD stack mirroring `FlashSale`, and (4) thread `userId` +
`quantity` through the two Pricing call sites.

## Technical Context

**Language/Version**: PHP 8.2+, Laravel 12, `declare(strict_types=1);`.

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/l5-repository`
(via `Modules\BaseModule\App\Repositories\CustomBaseRepository`),
`tucker-eric/eloquentfilter` (filters already exist). No new dependency.

**Storage**: MySQL/MariaDB (SQLite in-memory for tests). One additive
migration: `price_list_items.min_quantity` (nullable, default `1`).

**Testing**: PHPUnit feature tests under `Modules/PriceList/Tests/Feature`
(newly registered in `phpunit.xml`) plus a Pricing-side wiring test. **Written,
not executed** — `AGENTS.md` forbids running the suite without explicit owner
confirmation.

**Target Platform**: Existing Laravel API — Admin (`admin-api`) + Tenant
(`tenant-api`) guards; User/Vendor confirmed correctly absent.

**Performance Goals**: None beyond standard indexed lookups. The resolver's
existing composite index `(tenant_id, user_group_id, is_active)` and the
`variant_id` index on `price_list_items` cover the hot path.

**Constraints**:
- An expired/early price list must never apply — checked at resolution time,
  not cached past the window.
- `min_quantity` must gate the override per line.
- No response may reveal which list/group produced a price.
- `tenant_id` never trusted from the body — stamped from auth.
- Cross-tenant access returns **404**, never 403.

**Scale/Scope**: One new migration (one column). Full CRUD stack for PriceList's
3 models (one CRUD-service interface for UserGroup, one for PriceList, the
existing resolver interface fixed). Three repositories, two CRUD services, four
Admin/Tenant controllers, form requests, per-surface resources, two ACL configs,
routes. Two small cross-module edits in `Modules/Pricing`.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `user_groups`/`price_lists` are
  tenant-scoped via `tenant_id` from resolved context; `price_list_items` and
  `user_group_members` inherit scope; cross-tenant → 404. The resolver's query
  always filters `tenant_id` first. ✅
- **Principle II (Module-First Architecture)** — Pricing already depends only
  on `PriceListResolverInterface` (a scalar-only contract owned by PriceList);
  this spec keeps it that way and moves user→group resolution inside PriceList
  (the data owner). No new cross-module model imports. ✅
- **Principle III (Convention Over Invention)** — `ApiResponseTrait`,
  `BaseFormRequest`, `BaseController` hooks, eloquentfilter (filters already
  exist), per-surface resources — all mirroring `FlashSale`. No new enum
  needed (`is_active`/`is_default` stay booleans). ✅
- **Principle IV (Layered Guards and RBAC)** — new `config/acl.php` +
  `config/tenant_acl.php` with the doc's 10 permission keys; controllers set
  the guard via `Auth::setDefaultDriver(...)` and apply `permission:` /
  `tenantPermission:` middleware. ✅
- **Principle V (Migration Discipline)** — `min_quantity` migration is
  additive (`unsignedInteger`, nullable, default `1`) with a working `down()`. ✅
- **Principle VI (API Surface Consistency)** — routes use
  `api/{admin,tenant}/v1/...` prefixes and `<surface>-api.<entity>.<action>`
  names. ✅
- **Principle VII (Observability and Testability)** — feature tests from day
  one (written, not executed per repo rule); a Pricing-side test confirms the
  wiring doesn't regress the 5-stage pipeline. ✅

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/074-price-list/
├── plan.md            (this file)
├── research.md        (R1–R6 decisions)
├── data-model.md      (migration + entities + contracts)
├── quickstart.md      (validation scenarios)
├── contracts/api-contracts.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
Modules/PriceList/Database/migrations/
└── 2026_08_07_080300_add_min_quantity_to_price_list_items_table.php  # NEW

Modules/PriceList/App/
├── Contracts/
│   ├── PriceListResolverInterface.php       # MODIFIED — userId + quantity
│   ├── UserGroupServiceInterface.php        # NEW — extends BaseServiceInterface
│   └── PriceListServiceInterface.php        # NEW — extends BaseServiceInterface
├── DTOs/
│   └── PriceListPrice.php                   # UNCHANGED
├── Repositories/                             # NEW dir
│   ├── UserGroupRepository.php
│   ├── PriceListRepository.php
│   └── PriceListItemRepository.php
├── Services/
│   ├── PriceListResolver.php                # MODIFIED — currency/user-group/min-qty fixes
│   ├── UserGroupService.php                 # NEW
│   └── PriceListService.php                 # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/{UserGroupController,PriceListController}.php   # NEW
│   │   └── Tenant/{UserGroupController,PriceListController}.php  # NEW
│   └── Requests/Tenant/
│       ├── UserGroup/{StoreUserGroupRequest,UpdateUserGroupRequest,AddMembersRequest}.php
│       └── PriceList/{StorePriceListRequest,UpdatePriceListRequest,SyncItemsRequest}.php
├── resources/{Admin,Tenant}/                # NEW — per-surface resources
│   ├── UserGroup/{UserGroupResource,UserGroupCollection}.php
│   ├── PriceList/{PriceListResource,PriceListCollection}.php
│   └── PriceListItem/{PriceListItemResource,PriceListItemCollection}.php
├── Models/
│   ├── PriceListItem.php                    # MODIFIED — min_quantity fillable/cast
│   └── (UserGroup, PriceList unchanged)
└── Providers/PriceListServiceProvider.php   # MODIFIED — bindings + registerConfig

Modules/PriceList/config/
├── acl.php           # NEW
└── tenant_acl.php    # NEW

Modules/PriceList/routes/
├── admin-api.php     # MODIFIED — read-only user-groups index
├── tenant-api.php    # MODIFIED — full user-groups + price-lists + nested
├── user-api.php      # EMPTIED (Phase 1 — no User surface)
└── vendor-api.php    # UNCHANGED (correctly empty — Phase 2)

Modules/Pricing/App/Services/
├── Stages/BasePriceStage.php   # MODIFIED — pass userId + quantity to resolver
└── PriceResolver.php           # MODIFIED — displayCacheKey uses userId segment

phpunit.xml  # MODIFIED — add PriceList testsuite
```

**Structure Decision**: One additive migration. The full CRUD stack mirrors
`FlashSale`'s proven shape (three-contract split: CRUD service per entity +
the read-only resolver interface). Cross-module changes are two small,
surgical edits in `Modules/Pricing`. The resolver contract change
(`userGroupId` → `userId`) keeps the dependency direction correct — Pricing
passes a scalar `userId` and PriceList resolves groups internally.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
