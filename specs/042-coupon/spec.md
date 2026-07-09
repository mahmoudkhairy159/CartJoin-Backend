# Coupon Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 042
> **Module**: `Modules/Coupon/`

## Overview

`Coupon` lets Platform Admins and Tenant Admins create discount codes (percentage, fixed-amount, or free-shipping) that customers redeem at checkout, subject to usage limits, minimum order value, and product/category restrictions. Without it, tenants have no way to run promotional discount campaigns, and `Pricing`'s `CouponStage` — which already exists and is wired into the pricing pipeline — has nothing real to resolve against, since it currently reaches directly into Coupon's Eloquent models rather than a stable contract (a Module-First Architecture violation flagged in Pricing's own audit, specs/036-pricing-audit).

## Problem / Current State

`Modules/Coupon` is more built-out than a typical empty scaffold, but has zero business logic layer:

- **Present**: migrations for `coupons`, `coupon_translations`, `coupon_products`, `coupon_categories`, `coupon_redemptions` (dated 2026-06-20); Eloquent models (`Coupon`, `CouponRedemption`, `CouponProduct`, `CouponCategory`, `CouponTranslation`) with correct `Translatable`/`Filterable` traits and relations; `CouponFilter`/`CouponRedemptionFilter` filter classes; route files for all four surfaces (`admin-api.php`, `tenant-api.php`, `user-api.php`, `vendor-api.php`); a `User/CouponController.php` (unclear completeness, not yet business-logic-backed).
- **Missing entirely**: Contracts (no `CouponServiceInterface`, no `CouponPriceResolverInterface`), Services, Repositories, Enums (no `CouponType` backed enum despite every other discount-type field in the codebase using one), ACL config (`config/acl.php`/`tenant_acl.php`/`vendor_acl.php` don't exist), Requests (all `.gitkeep` only), Resources, tests.
- **Cross-module blocker**: `Modules/Pricing`'s `CouponStage` (`specs/036-pricing-audit`) currently imports `Coupon`'s Eloquent model directly and reads `tenant_id`, `code`, `is_active`, `starts_at/ends_at`, `usage_limit_global`/`used_count`, `is_stackable`, `max_discount_amount`, `min_order_amount`, `type`, `value` — but has **no per-user usage check, no product/category restriction check, and no vendor scope check** at all today, meaning even once a contract exists, Coupon's resolver must absorb all eligibility validation itself (Pricing's stage isn't equipped to do it). Additionally, `is_stackable` is read by `CouponStage` but **does not exist in any Coupon migration** — a live cross-module schema-drift bug this spec must resolve by owning the missing column.
- **Precedent correction**: Pricing's own spec (036) stated `CouponPriceResolverInterface` should live in `Modules/Pricing/App/Contracts/`, citing `FlashSalePriceResolverInterface` as precedent — but the real `FlashSalePriceResolverInterface` lives in `Modules/FlashSale/App/Contracts/` (the producer/owning module), not `Modules/Pricing`. This spec follows the *actual* precedent: Coupon owns its own resolver interface and implementation, matching FlashSale's already-correct pattern (and Pricing's spec 036 should be corrected in a follow-up, out of scope here).

## Outcome

`Modules/Coupon` gains a full Controller→Service→Repository→Model stack across Admin (cross-tenant CRUD)/Tenant (own-tenant CRUD)/User (redemption at checkout) surfaces; a `CouponPriceResolverInterface` contract (owned by Coupon, mirroring FlashSale's pattern) that performs full eligibility validation (active window, global/per-user usage caps, minimum order value, product/category restriction, stacking) in one call; `Modules/Pricing`'s `CouponStage` is updated to depend on this interface instead of Coupon's Eloquent models directly; the missing `is_stackable` column is added; baseline test coverage exists.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Coupon CRUD across tenants, view redemption history | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full Coupon CRUD for own tenant, view own tenant's redemption history | Own tenant only |
| Customer | `user-api` | Apply a coupon code at checkout (validated, not directly CRUD) | Own tenant (auto-scoped) |
| Vendor Admin | `vendor-api` | None in this spec (Phase 2 per documentation — vendor-funded coupons deferred) | N/A |

## User Stories

- As a **Tenant Admin**, I want **to create a percentage, fixed-amount, or free-shipping coupon with usage limits and minimum order value**, so that I can run promotional campaigns for my store.
- As a **Customer**, I want **to apply a valid coupon code at checkout and see the discount reflected in my total**, so that I benefit from active promotions.
- As a **Customer**, I want **an expired, over-limit, or ineligible coupon to be clearly rejected**, so that I understand why a discount didn't apply.
- As a **maintainer**, I want **`Pricing`'s `CouponStage` to depend on a stable Coupon-owned contract**, so that Coupon's internal implementation can evolve without breaking Pricing.

## Functional Requirements

### Coupon CRUD

**REQ-042-001**: Platform Admins and Tenant Admins must be able to create, read, update, and delete coupons, each with: a unique code (per tenant), a discount type (percentage/fixed/free-shipping), a value, an active date window, a global usage limit, a per-user usage limit, a minimum order value, an optional maximum discount cap (for percentage type), a stackability flag, and optional product/category restrictions.
- Acceptance: Creating a coupon with a code already used by the same tenant is rejected; the same code is allowed across different tenants.

### Coupon Redemption Resolution

**REQ-042-002**: A `CouponPriceResolverInterface` (owned by `Modules/Coupon`) must resolve a coupon code against a cart context (tenant, user, cart line items with product/category IDs, subtotal) and return either a discount result or a specific ineligibility reason, performing ALL of the following checks in one call: active flag, validity window, global usage cap, per-user usage cap, minimum order value, product/category restriction (if any rows exist for the coupon), and stackability compatibility with other active discounts.
- Acceptance: `Pricing`'s `CouponStage` calls this single interface method and receives a complete eligibility verdict — it does not need to run any of its own eligibility checks.

### Discount Types

**REQ-042-003**: The resolver must correctly compute the discount amount for all three types: percentage (capped by `max_discount_amount` if set), fixed (never exceeding the cart subtotal), and free-shipping (discount equal to the shipping total, applied only to the shipping line).
- Acceptance: A percentage coupon with a cap never discounts more than the cap; a fixed coupon never produces a negative order total; a free-shipping coupon zeroes out shipping without discounting the product subtotal.

### Redemption Lifecycle

**REQ-042-004**: A coupon redemption must be tracked through a `pending` (applied at order placement) → `confirmed` (payment succeeded) → `released` (payment failed/order cancelled, usage count reverted) lifecycle, recorded per-user in `coupon_redemptions`.
- Acceptance: A released redemption does not count against the coupon's global or per-user usage limit; a confirmed one does.

### Cross-Module Contract Correction

**REQ-042-005**: `Modules/Pricing`'s `CouponStage` must be updated to depend on `CouponPriceResolverInterface` (bound in `CouponServiceProvider`) instead of importing `Coupon`'s Eloquent models directly.
- Acceptance: No `Modules\Coupon\App\Models\*` import exists anywhere in `Modules/Pricing`.

### Missing Column Fix

**REQ-042-006**: The `coupons` table must gain the `is_stackable` column that `Pricing\CouponStage` already reads but that doesn't exist in any migration today.
- Acceptance: `coupons.is_stackable` exists and is documented in `documentation/modules/coupon.md`'s schema table.

### RBAC and Response Conventions

**REQ-042-007**: The module must ship `config/acl.php` and `config/tenant_acl.php` registering every permission key its Admin/Tenant controllers gate on, follow the `Store{Entity}Request`/`Update{Entity}Request` + `failedValidation()` convention, and use `{Entity}Resource`/`Base{Entity}Resource`/`{Entity}Collection` for API responses.
- Acceptance: Every `permission:`/`tenantPermission:` key used in the module's routes appears in the corresponding ACL config.

### Test Coverage

**REQ-042-008**: The Coupon module must have a `Modules/Coupon/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD across Admin/Tenant, resolver eligibility checks (each rejection reason individually), all three discount types, and the redemption lifecycle (pending/confirmed/released usage-count accounting).
- Acceptance: `php artisan test Modules/Coupon` runs and passes.

## Compliance Gaps

_Not applicable — this is an IMPLEMENT spec (module has no existing business logic to audit against). See Problem / Current State for what's missing._

## Success Criteria

- A coupon can be created, redeemed, and correctly rejected when ineligible (expired, over-limit, below minimum order, wrong product/category, non-stackable conflict) — customers see a clear reason.
- Coupon codes are unique per tenant, not globally.
- `Pricing\CouponStage` no longer imports Coupon's Eloquent models.
- The `is_stackable` schema-drift bug is resolved.
- `php artisan test Modules/Coupon` exists and passes.

## Tenant Isolation Rules

- Every `Coupon` record belongs to exactly one tenant; coupon codes are unique per `(tenant_id, code)`, not globally.
- `tenant_id` is never read from the request body for Tenant/User guards — resolved from the authenticated guard.
- Redemption resolution (REQ-042-002) is scoped to the requesting tenant's coupons only — a coupon code valid in Tenant A is invisible/inapplicable in Tenant B, even if the same code string exists in both.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Coupon (`coupons`) | Discount code definition | Yes |
| CouponTranslation | Per-locale name/description | Indirectly (via `coupon_id`) |
| CouponProduct / CouponCategory | Product/category restriction pivots | Indirectly (via `coupon_id`) |
| CouponRedemption | Per-user usage record with lifecycle status | Yes (via `coupon_id`/tenant) |

## Reference Modules

- `Modules/FlashSale` (specs/040-flash-sale-audit, this tier) — the actual, confirmed-correct precedent for a resolver-interface-owned-by-the-producer-module pattern (`FlashSalePriceResolverInterface`); Coupon mirrors this exactly.
- `Modules/Pricing` (specs/036-pricing-audit) — `CouponStage`'s current (incorrect) direct-model-import pattern is what REQ-042-005 fixes; also the source of the `is_stackable` schema-drift discovery.
- `Modules/Settings` (specs/032-settings) — closest sibling IMPLEMENT spec for a from-scratch module with real business rules, useful as a pattern reference for structuring this spec.

## Documentation Sources

- `documentation/modules/coupon.md`
- `documentation/business-rules.md` (Coupon Rules section)
- `documentation/planning/08-promotions-coupons.md`
- `documentation/api-reference.md`, `documentation/multitenancy.md`
- `specs/036-pricing-audit/spec.md`, `data-model.md`, `research.md` (CouponStage's current behavior and stated-but-incorrect interface-ownership decision)
- `.specify/memory/constitution.md` Principles I, II, III, IV

## Edge Cases

- What happens when two coupons are both marked stackable and both would apply to the same cart? → Resolved in Clarifications.
- Should `CouponPriceResolverInterface` reject an ineligible coupon with a single generic "not applicable" result, or a specific reason code the storefront can display? → Resolved in Clarifications.
- Should vendor-scoped coupons (Phase 2 per docs) leave any groundwork in this spec (e.g. a nullable `vendor_id` column), or be fully deferred with no schema hook at all? → Resolved in Clarifications.

## Assumptions

- Discount allocation across vendor sub-orders for Commission math (an explicitly open question in `documentation/modules/coupon.md`) is out of scope for this spec — Coupon computes a single cart-level discount; per-vendor allocation is Commission's (057, Tier 8) concern when that module is speced.
- `CouponRedemption.status` needs a new enum column if the current migration doesn't already have one (to be confirmed during `/speckit.plan`'s data-model phase against the actual migration file).

## Dependencies

- **Requires**: Pricing (036, already audited this rollout) — `CouponStage`'s existing behavior is the baseline this spec's resolver interface must fully replace.
- **Enables**: Promotion (046, Tier 5) — documented as depending on Coupon per `specs/SPEC-KIT-BACKLOG.md`'s dependency note ("Depends on Coupon (042) + Pricing (036-audit)").

## Out of Scope

- No vendor-funded/vendor-created coupons (Phase 2 per documentation) — Vendor surface stays unbuilt in this spec beyond the Clarifications decision on schema groundwork.
- No discount allocation across vendor sub-orders (Commission's future concern).
- No correction to `specs/036-pricing-audit`'s stated (incorrect) interface-ownership Clarification text — REQ-042-005 fixes the actual code, the prior spec's document is left as historical record with this spec noting the discrepancy.

## Clarifications

### Session 2026-07-08

- Q: How should two stackable coupons on the same cart interact — sum both discounts, or only apply the larger one? → A: Sum both discounts (subject to each coupon's own `max_discount_amount` cap and the overall constraint that total discount cannot exceed the cart subtotal), since `is_stackable` is a per-coupon flag explicitly meant to allow combination — a coupon marked stackable that only ever "wins" against other stackable coupons would make the flag meaningless. Rationale: the flag's name and documented intent ("stacking rules with FlashSale/Promotion") implies additive combination, not a tie-break.
- Q: Should resolver rejection return a generic result or a specific reason code? → A: Specific reason code (e.g. `expired`, `not_started`, `usage_limit_reached`, `below_minimum_order`, `product_not_eligible`, `not_stackable`), returned as part of the resolver's DTO, so the storefront can show a clear, specific message rather than a generic "coupon not applicable." Rationale: matches the User Story's explicit requirement that customers understand *why* a coupon didn't apply.
- Q: Should vendor-scoped coupon groundwork (e.g. nullable `vendor_id`) be added now? → A: No schema hook now — omit `vendor_id` entirely from this spec's migrations. Rationale: Convention Over Invention / YAGNI — adding a speculative nullable column for an explicitly Phase-2, not-yet-designed feature risks guessing the wrong shape (e.g. single vendor vs. many-to-many); Vendor's own precedent in this rollout (Vendor's audit, spec 030) shows dual-scoping needs careful design, not a bolted-on column added preemptively.

## Notes

- The interface-ownership correction (Coupon owns `CouponPriceResolverInterface`, not Pricing) is the most consequential decision in this spec — it corrects a stated-but-factually-wrong precedent claim in `specs/036-pricing-audit`, verified against FlashSale's actual, working implementation of the identical pattern.
