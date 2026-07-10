# Implementation Plan: OrderReturn Module — Implementation

**Branch**: `053-order-return` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/053-order-return/spec.md`

## Summary

OrderReturn has models/filters/migrations but no business logic layer. Its
own doc contains two contradictory state-machine descriptions — this plan
builds against the schema-matching one. It implements eligibility checking,
the documented status state machine (Tenant-Admin-authoritative per
Clarifications — Vendor Admin input is advisory), inspection-driven
restocking via Inventory's (049) real, already-correct
`InventoryServiceInterface`, and refund-triggering via `Refund`'s (052)
specced `RefundServiceInterface`. This closes out Tier 7's cross-module
wiring end to end.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository` — no new dependency. Calls `Modules\Inventory\App\Contracts\InventoryServiceInterface` directly (real code, not a lazy port). Consumes `Modules\Refund\App\Contracts\RefundServiceInterface` (052, specced but not yet implemented — resolved lazily, `FeatureUnavailableException` on missing binding, matching this rollout's established pattern for not-yet-built producers).

**Storage**: MySQL/MariaDB. No new migration — `return_requests`/`return_items`/`return_shipments` already exist and match the doc's schema (main section) exactly.

**Testing**: PHPUnit feature tests under `Modules/OrderReturn/tests/Feature`, to be registered in `phpunit.xml`.

**Target Platform**: Existing Laravel API, all four guards.

**Performance Goals**: None targeted beyond reusing Inventory's already-correct atomic restock path unchanged.

**Constraints**: Zero exchange/replacement flow in this MVP (schema-ready, not built, per Assumptions). Vendor actions on their own lines are advisory only — never directly transition `ReturnRequest.status` (per Clarifications).

**Scale/Scope**: One new backed-enum set (`ReturnStatus`, `ReturnItemCondition`, `RefundMethod`), full Controller→Service→Repository→Contract stack across 4 guards, 0 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — All return tables already carry (or inherit via parent) `tenant_id`; Vendor dual-scoping (REQ-053-003) reuses `047`/`049`/`050`/`052`'s established pattern.
- **Principle II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout; Inventory is called directly (real dependency), Refund is resolved lazily (specced-only dependency) — the distinction matches each dependency's actual current state, not a blanket lazy-everything approach.
- **Principle III (Convention Over Invention)** — New backed enums with the standard helper set; the Tenant-Admin-authoritative approval pattern reuses Order's (050) own resolved precedent rather than inventing a new authority model.
- **Principle IV (Layered Guards and RBAC)** — `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` all needed (currently absent).
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor,user}/v1/returns...` per the doc's own documented endpoint list.
- **Principle VII (Observability and Testability)** — Full feature-test coverage from day one, closing out this tier's testing rigor.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/053-order-return/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/OrderReturn/App/
├── Enums/
│   ├── ReturnStatus.php            # NEW — pending/approved/rejected/received/restocked/refunded/exchanged
│   ├── ReturnItemCondition.php     # NEW — new/good/damaged/unusable
│   └── RefundMethod.php            # NEW — original_payment/store_credit/exchange
├── Contracts/
│   ├── ReturnServiceInterface.php        # NEW
│   └── ReturnPolicyServiceInterface.php  # NEW
├── Exceptions/
│   ├── ReturnIneligibleException.php             # NEW
│   └── InvalidReturnStatusTransitionException.php # NEW
├── Repositories/
│   ├── ReturnRequestRepository.php  # NEW
│   └── ReturnItemRepository.php     # NEW
├── Services/
│   ├── ReturnPolicyService.php      # NEW — reads orderreturn.return_window_days (REQ-053-006)
│   └── ReturnService.php            # NEW — eligibility, state machine, restock (calls Inventory directly), refund trigger (lazy Refund port)
├── Http/
│   ├── Controllers/{Admin,Tenant,Vendor,User}/OrderReturnController.php   # NEW (User's replaces the stub)
│   ├── Requests/{Tenant,User}/OrderReturn/*Request.php                    # NEW
│   └── Resources/{Admin,Tenant,Vendor,User}/OrderReturn/{ReturnRequestResource,ReturnItemResource,ReturnRequestCollection}.php   # NEW
└── Providers/
    └── OrderReturnServiceProvider.php   # MODIFIED — bind ReturnServiceInterface/ReturnPolicyServiceInterface

Modules/OrderReturn/config/
├── acl.php          # NEW
├── tenant_acl.php    # NEW
└── vendor_acl.php    # NEW

Modules/OrderReturn/tests/Feature/   # NEW — ReturnEligibilityTest, ReturnStatusTransitionTest, VendorReturnScopingTest, ReturnRestockTest
```

**Structure Decision**: No new migrations. Full new Controller/Service/
Repository/Contract stack across all four guards, three new backed enums,
one direct real integration (Inventory), and one lazy specced-only
integration (Refund) — the two integration styles reflect each
dependency's actual current build state.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
