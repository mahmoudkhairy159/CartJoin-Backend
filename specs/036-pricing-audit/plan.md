# Implementation Plan: Pricing Module — Compliance Audit

**Branch**: `036-pricing-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/036-pricing-audit/spec.md`

## Summary

Pricing's pipeline architecture and test discipline are stronger than most audited modules, but this plan closes two severity-Critical gaps — the fourth occurrence of the Vendor tenant-resolution bug in this tier, and a genuine Module-First Architecture violation (Stages importing sibling Eloquent models directly) — plus a silent filter no-op, stale dependency documentation, an enum helper gap, a migration-convention note for future work, and extended pipeline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `brick/math`/bcmath — no new dependency. New contract interfaces bind to existing `Modules\Coupon`, `Modules\Promotion`, `Modules\PriceList` concrete classes (no new package).

**Storage**: MySQL/MariaDB. No schema change for this plan (REQ-036-006 governs future migrations only, not a retroactive rewrite).

**Testing**: PHPUnit feature/unit tests under `Modules/Pricing/tests`, already registered in `phpunit.xml`; extend `PriceResolverPipelineTest` (or add siblings) to cover all five stages, plus new Vendor dual-scoping and filter-fix tests.

**Target Platform**: Existing Laravel API, primarily the Vendor Product Price surface and the Stages service layer.

**Performance Goals**: No new performance target; contract-based access should not add meaningful overhead (same underlying queries, routed through an interface).

**Constraints**: Zero behavior regression to already-correct base-price/flash-sale/tax computation; REQ-036-002's refactor must produce byte-identical computed quotes for the same inputs.

**Scale/Scope**: Single module, 7 requirements (2 Critical, 2 High, 3 Medium).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — The dead `currentGuardIsAdmin()` trust branch (removed per Clarifications) was a latent Principle I trap; its removal closes that risk pre-emptively.
- **Principle II (Module-First Architecture)** — REQ-036-002 is the direct fix for this principle's violation (Stages importing sibling Eloquent models). NON-NEGOTIABLE. **This plan does not proceed without REQ-036-002 as a mandatory task.**
- **Principle III (Convention Over Invention)** — REQ-036-002's contract placement mirrors `FlashSalePriceResolverInterface`'s existing precedent; REQ-036-005 (enum helpers) matches the project-wide standard.
- **Principle IV (Layered Guards and RBAC)** — REQ-036-001 (Vendor dual-scoping) is NON-NEGOTIABLE. **This plan does not proceed without REQ-036-001 as a mandatory task.**
- **Principle V (Migration Discipline)** — REQ-036-006 governs future migrations only; no retroactive schema change in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-036-007 extends existing (already-registered) test coverage to the full pipeline.

No violations requiring Complexity Tracking justification — REQ-036-001 (Principle IV) and REQ-036-002 (Principle II) are the two NON-NEGOTIABLE gate concerns, both directly resolved as mandatory tasks.

## Project Structure

### Documentation (this feature)

```text
specs/036-pricing-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Pricing/
├── App/
│   ├── Contracts/
│   │   ├── CouponPriceResolverInterface.php   # NEW — REQ-036-002
│   │   ├── PromotionPriceResolverInterface.php # NEW — REQ-036-002
│   │   └── PriceListResolverInterface.php      # NEW — REQ-036-002
│   ├── Services/Stages/{CouponStage,PromotionStage,BasePriceStage}.php  # MODIFIED — depend on new interfaces, not sibling Models directly (REQ-036-002)
│   ├── Services/ProductPriceService.php  # MODIFIED — remove dead currentGuardIsAdmin() branch (Clarifications); fix Vendor tenant resolution (REQ-036-001)
│   ├── Http/Middleware/ResolveVendorTenantMiddleware.php  # NEW — REQ-036-001 (module-local, per 030/034/035 precedent)
│   ├── Filters/ProductPriceFilter.php  # MODIFIED — rename/alias method to match `active` request key (REQ-036-003)
│   ├── Enums/ProductPriceType.php  # MODIFIED — add standard helper set (REQ-036-005)
│   └── Providers/PricingServiceProvider.php  # MODIFIED — bind new interfaces to Coupon/Promotion/PriceList concrete classes; register new middleware
└── tests/  # MODIFIED — PriceResolverPipelineTest extended to all 5 stages; NEW ProductPriceVendorDualScopingTest, ProductPriceActiveFilterTest
```

```text
documentation/dependency-map.md   # MODIFIED — REQ-036-004, corrects Pricing's dependency list in both the diagram and table
```

**Structure Decision**: Three new contract interfaces (Pricing-owned, per Clarifications), one new middleware, no new migration. The layering fix is the largest change but is a dependency-direction refactor, not a logic change.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-036-001/002 resolve the two NON-NEGOTIABLE Principle IV/II gate concerns.*
