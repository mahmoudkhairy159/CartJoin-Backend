# Pricing Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Catalog (Tier 3, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 036
> **Module**: `Modules/Pricing/`

## Overview

`Pricing` computes final product prices through a resolver pipeline (base price → flash sale → promotion → coupon → tax stages), producing the price quote consumed at cart/checkout time. Tenant/vendor stamping is correctly guard-derived and never trusted from the request body; the pipeline architecture and `phpunit.xml`-registered test suite are real strengths. This audit found two Critical-adjacent gaps: the module's Stages reach directly into sibling modules' Eloquent models (`Coupon`, `Promotion`, `PriceList`) instead of contracts — a direct Module-First Architecture violation — and, on closer inspection of the shared `ResolvesTenantContext` trait Pricing depends on, the Vendor Product Price surface is the **fourth confirmed occurrence** in this tier of the `VendorAdmin.tenant_id`-doesn't-exist bug (after Vendor/030, Brand/034, Product/035), making vendor-facing price quotes silently wrong for vendor-api callers.

## Problem / Current State

- **Entities**: `ProductPrice` (base/tiered pricing), a Stage-pipeline (`BasePriceStage`, `FlashSaleStage`, `PromotionStage`, `CouponStage`, `TaxStage`) producing a `PriceQuote`/`PriceContext`.
- **Critical — Vendor tenant resolution silently wrong**: `ProductPriceService` uses the shared `App\Traits\ResolvesTenantContext` trait's `resolvedTenantId()`, which for the `vendor-api` guard reads `Auth::guard('vendor-api')->user()->tenant_id` — an attribute that doesn't exist on `VendorAdmin` (confirmed via model inspection). Every vendor-context price quote/list call in Pricing resolves a null/0 tenant, the same root-cause bug already found in `030-vendor-audit`, `034-brand-audit`, and `035-product-audit`. This audit's initial pass (mirroring the trait's own docblock, which claims correct guard-derivation) missed this until the trait's internals were checked directly against `VendorAdmin`'s actual columns — a reminder that "uses the shared helper" is not the same as "the shared helper is correct."
- **Critical — layering violation**: `Modules/Pricing/App/Services/Stages/{CouponStage.php, PromotionStage.php, BasePriceStage.php}` import and query `Coupon`, `Promotion`, and `PriceList` Eloquent models directly, rather than going through a `*Interface` contract. The module's own documentation acknowledges this ("Stages read sibling-module Models directly per Feature 017 Decision #1") but the decision itself contradicts constitution Principle II, mitigated only by `@todo` markers, not actual contracts. This is the single largest architectural gap in the module and the same class of problem `FlashSaleStage` already avoids correctly via `FlashSalePriceResolverInterface`.
- **High — silent filter no-op**: `Tenant/ProductPriceController` (and the Vendor equivalent) pass `request->only([..., 'active', ...])` into `ProductPriceFilter`, but the filter method is named `activeOnly`, not `active` — `tucker-eric/eloquentfilter` maps the request key `active` to a method literally named `active()`, which doesn't exist, so the documented "active" list filter is silently ignored (no error, filter just never applies).
- **High — dependency-map documentation drift**: `documentation/dependency-map.md`'s Mermaid diagram and its table row disagree with each other and with actual code — the diagram omits `FlashSale`/`Promotion`/`PriceList`, the table omits `Promotion`/`PriceList`, but `PromotionStage.php`/`BasePriceStage.php` import `Modules\Promotion` and `Modules\PriceList` directly.
- **Medium — enum helper gap**: `ProductPriceType` enum has only `values()`/`labels()`/`label()`, missing the mandated `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName` helper set.
- **Medium — migration convention deviation**: `product_prices` migration uses `unsignedBigInteger` + manual `$table->foreign(...)` for tenant/vendor/variant FKs instead of the constitution's mandated `foreignId(...)->constrained(...)->cascadeOnDelete()` idiom. Functionally equivalent (cascade delete present) but a documented deviation.
- **Medium — untested stage interplay**: `PriceResolverPipelineTest` only covers base+flash-sale stages; promotion/coupon/tax stages have no end-to-end pipeline test, and there's no explicit test for quantity-tier interplay with promotion eligibility.
- **Low — dead admin-trust branch**: `ProductPriceService`'s `currentGuardIsAdmin()` branch (trusting a request-supplied `tenant_id`) is currently unreachable dead code since `admin-api.php` is an empty route file with no admin controller — but it's a live tenant-isolation trap (Principle I) waiting for the first admin controller to be wired without re-review.
- **Low — documentation understates current state**: `documentation/modules/pricing.md`'s TODO list claims "user-group and vendor-specific price overrides" are outstanding, but `PriceContext`/`BasePriceStage` already partially support `userGroupId`-scoped price-list overrides.
- **Confirmed compliant**: FormRequest `failedValidation()` overrides, non-vendor tenant/vendor stamping (never trusted from body), 404-vs-403 cross-tenant handling, money/bcmath scale usage across stages, `phpunit.xml` registration (tests exist and are registered), RBAC key parity across `acl.php`/`tenant_acl.php`/`vendor_acl.php`.

## Outcome

The Vendor Product Price surface resolves tenant scope correctly (via the same `X-Tenant-ID` + approved-`tenant_vendors` mechanism established in `030`/`034`/`035`, applied to Pricing's own vendor controller/service call site); Coupon/Promotion/PriceList Stages read through contracts instead of directly importing sibling Eloquent models; the `active` filter actually filters; the dependency-map documentation is corrected and reconciled with real imports; the enum carries the standard helper set; the migration's FK style is brought in line with convention (new tables only — no retroactive migration rewrite); pipeline test coverage extends to all five stages — with zero regression to already-correct base/flash-sale pricing behavior.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Manage tenant product prices, view quotes | Own tenant only |
| Vendor Admin | `vendor-api` | Manage own vendor's product prices, view quotes — currently broken | Should be: own vendor's approved tenant workspace |
| Customer | `user-api` | Receive computed price quotes at cart/checkout | Own tenant (auto-scoped) |

## User Stories

- As a **Vendor Admin**, I want **price quotes and price management to actually reflect my approved tenant workspace**, so that I'm not silently seeing wrong or empty pricing data.
- As a **maintainer**, I want **Pricing's Stages to depend on Coupon/Promotion/PriceList through contracts, not their Eloquent models directly**, so that those modules can evolve their internal schema without breaking Pricing.
- As a **Tenant Admin**, I want **the `active` filter to actually filter the price list**, so that I can find active/inactive prices without scanning the full unfiltered list.
- As a **maintainer**, I want **the dependency-map documentation to match Pricing's real imports**, so that future audits and architecture reviews aren't misled about the module's true coupling.

## Functional Requirements

### Vendor Tenant Resolution (Critical)

**REQ-036-001**: Pricing's vendor-facing price endpoints/service calls must resolve their active tenant workspace from a validated `X-Tenant-ID` header, checked against an `approved` `tenant_vendors` row, instead of the broken `resolvedTenantId()` path for the `vendor-api` guard.
- Acceptance: A vendor admin approved for Tenant A, querying/managing prices with `X-Tenant-ID: A`, gets correct Tenant A price data; a missing/invalid/non-approved header returns 404, not a null-tenant query result.

### Layering Compliance (Critical)

**REQ-036-002**: `CouponStage`, `PromotionStage`, and `BasePriceStage` must read `Coupon`, `Promotion`, and `PriceList` data through a contract interface (e.g. `CouponPriceResolverInterface`, `PromotionPriceResolverInterface`, `PriceListResolverInterface`), matching the pattern `FlashSaleStage` already uses via `FlashSalePriceResolverInterface`, instead of importing and querying those modules' Eloquent models directly.
- Acceptance: No `use Modules\{Coupon,Promotion,PriceList}\App\Models\*` import remains in any `Modules/Pricing/App/Services/Stages/*.php` file; the pipeline's computed quotes are unchanged for identical inputs.

### Filter Fix

**REQ-036-003**: The `active` list filter for product prices must actually filter results, matching its documented behavior.
- Acceptance: Listing product prices with `active=1`/`active=0` returns only matching records, on both Tenant and Vendor surfaces.

### Documentation Correction

**REQ-036-004**: `documentation/dependency-map.md`'s Mermaid diagram and dependency table must both list `Product`, `Coupon`, `FlashSale`, `Promotion`, `PriceList`, `Tax` as Pricing's actual upstream dependencies, consistently with each other and with real code imports.
- Acceptance: The diagram and table agree with each other and with a grep of `Modules/Pricing`'s actual `use Modules\*` imports.

### Enum and Migration Convention

**REQ-036-005**: `ProductPriceType` must implement the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`).
- Acceptance: `ProductPriceType` exposes the same helper methods as `Modules\Tenant\App\Enums\TenantTypeEnum`.

**REQ-036-006**: Any new Pricing migration going forward must use `foreignId(...)->constrained(...)->cascadeOnDelete()` for tenant/vendor/variant FKs, per constitution Principle V. (No retroactive rewrite of the existing `product_prices` migration — changing a shipped migration's column definition is out of scope; this requirement governs future Pricing migrations.)
- Acceptance: Any new migration added to `Modules/Pricing/Database/migrations` after this spec uses the `foreignId` idiom.

### Test Coverage Extension

**REQ-036-007**: `PriceResolverPipelineTest` (or a new sibling test) must cover the full stage pipeline (base → flash sale → promotion → coupon → tax), not just base+flash-sale.
- Acceptance: A single test run exercises all five stages end-to-end with assertions on the final computed quote.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor price surface resolves tenant via nonexistent `VendorAdmin.tenant_id` (via the shared, broken `ResolvesTenantContext` trait) | Constitution Principle IV (NON-NEGOTIABLE) | Critical |
| Stages import and query `Coupon`/`Promotion`/`PriceList` Eloquent models directly instead of via contracts | Constitution Principle II | Critical |
| `active` filter silently no-ops (method name mismatch: `active` vs `activeOnly`) | Documented endpoint behavior | High |
| `documentation/dependency-map.md` diagram and table both stale/inconsistent with real imports | Documentation drift | High |
| `ProductPriceType` enum missing standard helper set | Constitution Principle III | Medium |
| `product_prices` migration uses manual FK style instead of `foreignId()->constrained()` | Constitution Principle V | Medium |
| Pipeline test coverage stops at base+flash-sale; no promotion/coupon/tax end-to-end test | Constitution Principle VII | Medium |
| Dead `currentGuardIsAdmin()` trust branch (currently unreachable, live trap for future admin controller) | Constitution Principle I | Low |
| `documentation/modules/pricing.md` TODOs understate current user-group/price-list override support | Documentation drift | Low |

## Success Criteria

- Vendor price quotes/management reflect the correct, approved tenant workspace — never a null-tenant result.
- No Pricing Stage imports a sibling module's Eloquent model directly; all cross-module reads go through contracts.
- The `active` filter actually filters product price listings.
- `documentation/dependency-map.md` accurately reflects Pricing's real dependencies.
- `ProductPriceType` exposes the standard enum helper set.
- Full five-stage pipeline has end-to-end test coverage.
- No behavior change to already-correct base-price/flash-sale computation, tax calculation, or bcmath scale handling.

## Tenant Isolation Rules

- Every `ProductPrice` record belongs to exactly one tenant, invisible to other tenants.
- The Vendor surface must be dual-scoped: `vendor_id` from the JWT AND `tenant_id` from a validated `X-Tenant-ID` header, with the `tenant_vendors` relationship `approved` — the gap REQ-036-001 closes.
- The dead `currentGuardIsAdmin()` trust branch must not be relied upon or extended until a real admin controller exists and is itself audited for correct tenant handling.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| ProductPrice | Base/tiered price record for a product/variant | Yes |
| PriceQuote / PriceContext | Computed pipeline output (not persisted) | Derived, tenant-scoped via inputs |

## Reference Modules

- `Modules/Vendor` (specs/030-vendor-audit), `Modules/Brand` (specs/034-brand-audit), `Modules/Product` (specs/035-product-audit) — direct precedent for the Vendor dual-scoping fix (REQ-036-001); this is the fourth occurrence in this tier, reinforcing the case for the separately-flagged shared-trait fix.
- `Modules/Pricing`'s own `FlashSaleStage`/`FlashSalePriceResolverInterface` — the module's own correct pattern for cross-module contract access; REQ-036-002 makes `CouponStage`/`PromotionStage`/`BasePriceStage` consistent with it.

## Documentation Sources

- `documentation/modules/pricing.md`
- `documentation/dependency-map.md` (to be corrected per REQ-036-004)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md` Principles I, II, III, IV (NON-NEGOTIABLE), V, VII
- `specs/030-vendor-audit/spec.md`, `specs/034-brand-audit/spec.md`, `specs/035-product-audit/spec.md` (dual-scoping precedent)

## Edge Cases

- Should the new Coupon/Promotion/PriceList contract interfaces live in `Modules/Pricing/App/Contracts` (Pricing defines what it needs) or in each respective owning module (`Modules/Coupon`, etc., defines what it exposes)? → Resolved in Clarifications.
- What should happen to the dead `currentGuardIsAdmin()` branch — remove it now, or leave it with a stronger guard/test until an admin controller is actually built? → Resolved in Clarifications.

## Assumptions

- REQ-036-001 reuses the same module-local middleware/resolution pattern established in `030`/`034`/`035` rather than waiting for the shared-trait cross-cutting fix.
- REQ-036-002's contract extraction preserves identical computed output for the same inputs — this is a dependency-direction refactor, not a pricing-logic change.

## Dependencies

- **Requires**: `specs/030-vendor-audit`, `specs/034-brand-audit`, `specs/035-product-audit` (dual-scoping precedent, now confirmed to also apply here).
- **Enables**: Any future audit of `Coupon`, `Promotion`, or `PriceList` modules — REQ-036-002's new contracts become the integration point those modules' own audits should verify against.

## Out of Scope

- No change to the base-price/flash-sale computation logic itself — confirmed correct.
- No retroactive migration rewrite for `product_prices`' existing FK style (REQ-036-006 governs future migrations only).
- No redesign of the tax calculation stage.

## Clarifications

### Session 2026-07-08

- Q: Should the new Coupon/Promotion/PriceList contract interfaces live in `Modules/Pricing/App/Contracts` or in each owning module? → A: In `Modules/Pricing/App/Contracts`, mirroring the existing `FlashSalePriceResolverInterface` precedent (already defined within Pricing itself, bound to an implementation that Pricing's own `ServiceProvider` wires up by resolving the sibling module's concrete class). Rationale: Convention Over Invention — this is the exact pattern already proven in the same module; defining the interfaces in the owning modules instead would require those modules' ServiceProviders to know about Pricing's needs, inverting the natural dependency direction (Pricing depends on Coupon/Promotion/PriceList, not vice versa).
- Q: Should the dead `currentGuardIsAdmin()` branch be removed now or hardened? → A: Remove it now. Rationale: `admin-api.php` is confirmed empty with no admin controller anywhere in the module; keeping speculative, untested trust logic around "in case an admin controller is added later" is exactly the kind of premature/unused code path the codebase's conventions discourage — when an admin surface is actually built, it should be added (and audited) together with its own correct tenant-handling logic, not resurrect a dormant branch that was never exercised.

## Notes

- The Vendor tenant-resolution bug found here is the fourth confirmed occurrence in this tier alone (Vendor/030, Brand/034, Product/035, Pricing/036) — all trace to the same root cause in the shared `app/Traits/ResolvesTenantContext.php`, already flagged as its own cross-cutting fix outside the spec-kit rollout.
