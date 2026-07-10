# Implementation Plan: Promotion Module — Implementation

**Branch**: `046-promotion` | **Date**: 2026-07-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/046-promotion/spec.md`

## Summary

Promotion is schema-and-model-complete but has zero business logic layer.
Critically, `Pricing`'s already-shipping `PromotionStage` directly queries
Promotion's Eloquent models (a self-documented `@todo` Module-First
Architecture violation, the third and final occurrence of the pattern already
corrected for Coupon in `042-coupon`) and contains a live bug: it compares the
`status` enum column to PHP `true`, which MySQL resolves against the enum's
internal index — matching `'draft'` (index 1), never `'active'` (index 2).
This plan builds the full Controller→Service→Repository→Model stack for
Tenant Admin CRUD, extracts a `PromotionResolverInterface` (owned by
Promotion, mirroring Coupon's/FlashSale's pattern) that `Pricing`'s
`PromotionStage` consumes instead of querying models directly — fixing the
status bug as part of that same refactor — adds a real `is_stackable` column,
and wires redemption-row writes on order confirmation.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new package dependency. `astrotomic/laravel-translatable` is not needed — `Promotion.name`/`type` are plain strings per the existing migration, no translation requirement documented.

**Storage**: MySQL/MariaDB. **New migration required**: add `is_stackable` (boolean, default `true`) to `promotions`. All other work is logic-layer (Service/Repository/Contract) against the existing `promotions`/`promotion_rules`/`promotion_rewards`/`promotion_redemptions` tables.

**Testing**: PHPUnit feature tests under `Modules/Promotion/tests/Feature`, to be registered in `phpunit.xml` (confirmed absent via `grep -n "Promotion" phpunit.xml` — no match).

**Target Platform**: Existing Laravel API, Tenant guard for CRUD (`auth:tenant-api`); the Pricing pipeline (already live) is the sole consumer of the resolver, not a new HTTP surface.

**Performance Goals**: None targeted by this plan beyond preserving `PromotionStage`'s existing single-query-per-cart-line resolution cost; the new resolver method should not introduce N+1s across rules/rewards for the one selected promotion.

**Constraints**: Zero behavior regression to the currently-correct parts of `PromotionStage` (variant/product targeting via `isVariantEligible()`, percentage/fixed reward computation) while fixing the status bug and removing the direct model dependency in the same change.

**Scale/Scope**: Single module + one cross-module refactor, 6 requirements (2 High, 4 Medium), 1 new migration (`is_stackable`), 1 new config file (`tenant_acl.php`).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS by design: all four tables carry their own `tenant_id`; REQ-046-001/002's CRUD is Tenant Admin-scoped to the authenticated tenant, never the request body; cross-tenant promotion IDs return 404.
- **Principle II (Module-First Architecture)** — REQ-046-003 directly closes a High-severity violation (`Pricing` querying Promotion's models directly, self-documented as a `@todo` in the code); this plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle (II) are rejected. New Service/Repository/Contract layering follows `Controller → ServiceInterface → Service → Repository → Model` throughout.
- **Principle III (Convention Over Invention)** — REQ-046-003's `PromotionResolverInterface` placement (owned by the producer module) and REQ-046-006's redemption-write pattern both reuse Coupon's (042) and FlashSale's already-established conventions rather than inventing new ones.
- **Principle IV (Layered Guards and RBAC)** — REQ-046-001/002 require `config/tenant_acl.php` (currently absent) defining `promotions.show`/`create`/`update`/`destroy` keys, checked via `tenantPermission:<key>` middleware — no endpoint ships without both a guard and a permission check.
- **Principle V (Migration Discipline)** — REQ-046-005's new `is_stackable` migration is additive (safe boolean default) with a correct `down()`.
- **Principle VI (API Surface Consistency)** — New Tenant routes follow `api/tenant/v1/promotions`, route names `tenant-api.promotions.*`. The existing wrongly-wired `user-api.php` `apiResource` is removed per REQ-046 (User is `public`, not a CRUD actor, per the doc's own actor table).
- **Principle VII (Observability and Testability)** — REQ-046-003's resolver and REQ-046-006's redemption-write both get feature-test coverage; this plan adds the first tests for the module.

No violations requiring Complexity Tracking justification — REQ-046-003 (High, Principle II) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/046-promotion/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Promotion/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_add_is_stackable_to_promotions_table.php   # NEW — REQ-046-005
├── App/
│   ├── Contracts/
│   │   ├── PromotionServiceInterface.php       # NEW
│   │   └── PromotionResolverInterface.php      # NEW — consumed by Pricing (REQ-046-003)
│   ├── Services/
│   │   └── PromotionService.php                # NEW — activation/overlap validation (REQ-046-002), resolve() impl (REQ-046-003)
│   ├── Repositories/
│   │   └── PromotionRepository.php             # NEW — extends CustomBaseRepository
│   ├── Http/
│   │   ├── Controllers/Tenant/PromotionController.php   # NEW — CRUD + activate action
│   │   ├── Requests/Tenant/Promotion/{Store,Update}PromotionRequest.php  # NEW
│   │   └── Controllers/User/PromotionController.php     # REMOVED (wrong actor — REQ-046 compliance gap)
│   ├── resources/Tenant/Promotion/{PromotionResource,PromotionCollection}.php  # NEW
│   └── Providers/
│       └── PromotionServiceProvider.php        # MODIFIED — registerServices() binding both interfaces, registerConfig()
├── config/
│   └── tenant_acl.php   # NEW — REQ-046-001/002
├── routes/
│   ├── tenant-api.php   # MODIFIED — real CRUD routes replacing the empty file
│   └── user-api.php     # MODIFIED — apiResource removed
└── tests/Feature/   # NEW — PromotionControllerTest, PromotionActivationTest, PromotionResolverTest

Modules/Pricing/App/Services/Stages/
└── PromotionStage.php   # MODIFIED — depends on PromotionResolverInterface (DI), status bug fixed as part of the same change (REQ-046-003, REQ-046-004)
```

**Structure Decision**: One new additive migration (`is_stackable`), one new
config file (`tenant_acl.php`), a full new Service/Repository/Contract layer
under `Modules/Promotion`, and a targeted refactor of one existing file
outside the module (`Pricing`'s `PromotionStage`) to consume the new
contract instead of querying models directly — the only cross-module file
touched, consistent with how `042-coupon` refactored `CouponStage`.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-046-003 resolves the one NON-NEGOTIABLE Principle II gate concern.*
