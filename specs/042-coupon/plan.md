# Implementation Plan: Coupon Module — Implementation

**Branch**: `042-coupon` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/042-coupon/spec.md`

## Summary

Coupon has migrations/models/filters but zero business logic. This plan builds the full Controller→Service→Repository→Model stack across Admin/Tenant/User surfaces, a `CouponPriceResolverInterface` owned by Coupon (correcting a mistaken interface-ownership precedent in Pricing's own spec), full eligibility-validation logic (window, usage caps, minimum order, product/category restriction, stacking), the redemption lifecycle, the missing `is_stackable` column, and updates `Pricing\CouponStage` to depend on the new contract instead of Coupon's Eloquent models.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — all already present, no new dependency.

**Storage**: MySQL/MariaDB. **New migrations**: add `is_stackable` (boolean) to `coupons`; confirm/add a `status` enum column to `coupon_redemptions` if not already present (verify against the actual migration during Phase 1).

**Testing**: PHPUnit feature tests under `Modules/Coupon/tests/Feature`, registered in `phpunit.xml`; must cover every eligibility-rejection reason code individually.

**Target Platform**: Existing Laravel API, Admin/Tenant/User surfaces (Vendor surface not built this spec, per Clarifications).

**Performance Goals**: Resolver eligibility check must run as part of the existing Pricing pipeline's per-request evaluation — no N+1 across product/category restriction checks (batch-load `coupon_products`/`coupon_categories` for the cart's line items in one query).

**Constraints**: `Pricing\CouponStage`'s observable pricing behavior (which fields it reads today, per `specs/036-pricing-audit/data-model.md`) must be preserved or improved, not regressed, once it switches to the new interface.

**Scale/Scope**: New module logic, 8 requirements, 1-2 new migrations, 1 new cross-module contract, 1 modification to an already-audited sibling module (Pricing).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — Coupon codes unique per `(tenant_id, code)`; resolver scoped to the requesting tenant; `tenant_id` never from body for Tenant/User guards.
- **Principle II (Module-First Architecture)** — REQ-042-005 is this plan's direct response to a Module-First violation found in Pricing's own audit (036) — Coupon owning its resolver interface and Pricing depending only on the interface is the correct shape.
- **Principle III (Convention Over Invention)** — The Coupon-owns-its-resolver-interface decision directly follows FlashSale's (040, this tier) already-proven identical pattern, correcting a stated-but-wrong precedent in Pricing's spec.
- **Principle IV (Layered Guards and RBAC)** — REQ-042-007 ships `acl.php`/`tenant_acl.php` from the start; no vendor surface built, so no `vendor_acl.php` needed yet.
- **Principle V (Migration Discipline)** — New migrations are additive with correct `down()`s.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/coupon/...` and `<surface>-api.coupons.<action>` naming from the start.
- **Principle VII (Observability and Testability)** — REQ-042-008 builds test coverage in from day one, per this module being net-new.

No violations requiring Complexity Tracking justification — REQ-042-005 (Module-First fix) is itself the resolution to the one principle concern this plan touches.

## Project Structure

### Documentation (this feature)

```text
specs/042-coupon/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Coupon/
├── Database/migrations/
│   ├── YYYY_MM_DD_HHMMSS_add_is_stackable_to_coupons_table.php   # NEW — REQ-042-006
│   └── YYYY_MM_DD_HHMMSS_add_status_to_coupon_redemptions_table.php   # NEW if not already present — REQ-042-004
├── App/
│   ├── Contracts/{CouponServiceInterface,CouponRepositoryInterface,CouponPriceResolverInterface}.php   # NEW
│   ├── Services/{CouponService,CouponPriceResolver}.php   # NEW
│   ├── Repositories/{CouponRepository,CouponRedemptionRepository}.php   # NEW
│   ├── DTOs/{CouponDiscountResult,CouponEligibilityResult}.php   # NEW — REQ-042-002/003, carries reason codes per Clarifications
│   ├── Enums/{CouponType,CouponRedemptionStatus}.php   # NEW
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant,User}/CouponController.php   # NEW
│   │   ├── Requests/{Admin,Tenant}/Coupon/{Store,Update}CouponRequest.php   # NEW
│   │   └── Resources/{Admin,Tenant,User}/Coupon/{CouponResource,BaseCouponResource,CouponCollection}.php   # NEW
│   └── Providers/CouponServiceProvider.php   # MODIFIED — bind all interfaces, register ACL config
├── config/{acl.php,tenant_acl.php}   # NEW — REQ-042-007
└── tests/Feature/   # NEW

Modules/Pricing/App/Services/Stages/CouponStage.php   # MODIFIED — depend on CouponPriceResolverInterface (REQ-042-005)
```

**Structure Decision**: Standard module-scaffold shape mirroring every other audited module this rollout (Service/Repository/Contracts split), plus one cross-module edit to Pricing's `CouponStage`.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
