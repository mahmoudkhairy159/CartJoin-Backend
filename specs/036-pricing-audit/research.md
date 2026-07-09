# Phase 0 Research: Pricing Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: `ResolveVendorTenantMiddleware` for `Modules/Pricing`, mirroring `030`/`034`/`035`

- **Rationale**: Fourth confirmed occurrence of the identical bug class. `ProductPriceService` used the shared `ResolvesTenantContext` trait believing it correctly derived tenant scope — but the trait itself has the bug for the `vendor-api` guard. Rather than depend on the (separately flagged) shared-trait fix landing first, Pricing gets its own module-local middleware, consistent with how `034`/`035` scoped their own fixes.
- **Alternatives considered**: Keep using `ResolvesTenantContext` and wait for its cross-cutting fix (rejected — same reasoning as `034`/`035`: the vendor price surface is confirmed wrong today, and waiting extends the window of silently-incorrect vendor pricing).

## Decision: Extract `CouponPriceResolverInterface`, `PromotionPriceResolverInterface`, `PriceListResolverInterface`, owned by `Modules/Pricing`

- **Rationale**: Directly mirrors the already-correct `FlashSalePriceResolverInterface` pattern in the same module — proven, in-repo precedent rather than a new design. Per Clarifications, ownership sits in Pricing (the consuming module) because Pricing is the one with the dependency, not Coupon/Promotion/PriceList.
- **Alternatives considered**: Define the interfaces in each owning module (rejected per Clarifications — inverts the natural dependency direction, would require those modules to know about Pricing's specific needs).

## Decision: Fix `ProductPriceFilter`'s `active` method name mismatch

- **Rationale**: `tucker-eric/eloquentfilter` maps request key `active` to a method named `active()`; the filter class currently defines `activeOnly()` instead. Renaming (or adding an alias) is the minimal fix — no filter-framework change needed.
- **Alternatives considered**: Change the request key sent by controllers to `activeOnly` instead (rejected — `active` is the documented, already-used key in `documentation/modules/pricing.md`'s endpoint list; changing the public contract is a bigger, unnecessary change than fixing the filter method name).

## Decision: Remove the dead `currentGuardIsAdmin()` branch now (per Clarifications)

- **Rationale**: No admin controller exists in Pricing (`admin-api.php` confirmed empty); the branch is unreachable and represents a live Principle I trap waiting for the first admin controller. Removing it now means a future admin surface must be built (and audited) with correct tenant-handling from the start, rather than reactivating dormant, unaudited trust logic.
- **Alternatives considered**: Harden the branch with additional validation now (rejected per Clarifications — speculative work for a surface that doesn't exist yet; better to build it correctly when actually needed).

## Decision: Correct `documentation/dependency-map.md` to list all real Pricing dependencies

- **Rationale**: A grep-confirmed mismatch between the diagram, the table, and actual `use Modules\*` imports in `Modules/Pricing`. This is a pure documentation fix — no code change.
- **Alternatives considered**: None; straightforward correction.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Base-price/flash-sale computation and bcmath scale usage** — confirmed correct.
- **FormRequest `failedValidation()` overrides** — confirmed correct via `BaseFormRequest`.
- **Non-vendor tenant/vendor stamping** — confirmed never trusted from body for tenant-api.
- **`phpunit.xml` registration** — confirmed Pricing's tests are registered and passing today; REQ-036-007 extends coverage, it doesn't establish it from zero.
- **RBAC key parity** — confirmed `acl.php`/`tenant_acl.php`/`vendor_acl.php` match routes.
