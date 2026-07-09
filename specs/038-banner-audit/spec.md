# Banner Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 038
> **Module**: `Modules/Banner/`

## Overview

`Banner` manages tenant-scoped promotional banner placements (homepage hero, category top, sidebar, popup, etc.) with multilingual translations, scheduling, and caching, across Admin (global), Tenant (own-tenant CRUD), and User (read-only storefront) surfaces. Confirmed via full code read: the module is far more mature than `documentation/modules/banner.md` currently documents (the doc claims "Scaffolded — stubs," which is stale). The audit's main finding is a repeat of this rollout's recurring systemic bug — tenant resolution falls back to reading a `tenant_id` attribute off `VendorAdmin`, which doesn't exist — plus an undocumented admin-write exception to the tenant-isolation rule and zero test coverage.

## Problem / Current State

- **Entities**: `Banner` (`banners`, `tenant_id`, `placement` enum, scheduling window, sort order), `BannerTranslation` (title/description/CTA per locale).
- **Recurring systemic bug — vendor tenant resolution**: `BannerService::resolvedTenantId()` (lines 158-161) and `User/BannerController.php` (lines 41-48) both fall back to reading `Auth::guard('vendor-api')->user()->tenant_id`, but `VendorAdmin` has no `tenant_id` column — the same bug already found and fixed in Vendor (030), Brand (034), Product (035), Pricing (036). Currently non-exploitable in practice only because `Modules/Banner/routes/vendor-api.php` is an empty stub, but the broken resolution code is live and will silently stamp `tenant_id = 0` the moment any vendor route is added or a vendor token reaches these methods.
- **Undocumented tenant-isolation exception**: Admin `store`/`update` trusts `tenant_id` directly from the request body (`StoreBannerRequest` requires `tenant_id`, `BannerService::createOne` passes it straight through). This is intentional — Admin is the one legitimate cross-tenant-write actor — but Principle I's "never from the request body" rule has no documented carve-out for this case anywhere in the module or its docs.
- **Doc-vs-code drift**: `documentation/modules/banner.md` describes the module as scaffolded stubs and documents `placement` as a 4-value string enum; the real code is a full Controller→Service→Repository→Model stack with a 6-value `tinyInteger`-backed `BannerPlacement` enum, caching, and scheduling — and the doc's MVP acceptance criterion ("click tracking") has zero implementation (no click endpoint, no tracking column) anywhere in the module.
- **Dead vendor wiring**: `routes/vendor-api.php` is registered by `RouteServiceProvider::mapVendorApiRoutes()` but is an empty stub, and no `config/vendor_acl.php` exists — inconsistent with the doc's "Phase 2 vendor-sponsored banner slots" note.
- **Enum convention deviation**: `BannerPlacement` implements custom `values()`/`labels()`/`keys()`/`fromKey()` instead of the project's standard `getValues`/`getNames`/`toArray`/`isValidValue`/`isValidName`/`label()` helper set.
- **Zero test coverage**; `Modules/Banner/tests` contains only `.gitkeep`, and the module is absent from root `phpunit.xml`.
- **Minor**: `getActiveForPlacement()` eager-loads `translations` for all locales rather than the active app locale, unnecessarily inflating storefront cache payload size; tenant filtering is manually duplicated across Filter/Controller/Service layers rather than centralized.
- **Confirmed compliant**: layering, `ApiResponseTrait` envelope, `failedValidation()` overrides, migrations have working `down()`s, ACL keys for Admin/Tenant surfaces match config.

## Outcome

The vendor-guard `tenant_id` resolution bug is fixed (either by removing the dead vendor fallback entirely until a real vendor surface is designed, or by wiring a correct dual-scope resolution if vendor banners are in scope now); the Admin body-sourced `tenant_id` exception is explicitly documented as the one sanctioned case; `documentation/modules/banner.md` is corrected to reflect actual implementation status; the enum gains the standard helper set; baseline test coverage exists and runs via `php artisan test Modules/Banner` — zero behavior regression to already-working CRUD, scheduling, and storefront display.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Banner CRUD across all tenants (body-sourced `tenant_id`, sanctioned exception) | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full Banner CRUD for own tenant | Own tenant only |
| Customer | `user-api` | Read-only active banners by placement (storefront display) | Own tenant (auto-scoped from guard) |
| Vendor Admin | `vendor-api` | None today (routes stubbed) — resolution code path is dead but present | N/A (out of scope until designed) |

## User Stories

- As a **maintainer**, I want **the broken vendor-guard tenant resolution removed or fixed**, so that no future vendor-facing banner route silently stamps `tenant_id = 0`.
- As a **Platform Admin**, I want **my ability to set `tenant_id` directly on banner creation to remain intact but explicitly documented as sanctioned**, so that this isn't mistaken for a tenant-isolation bug in a future audit.
- As a **maintainer**, I want **`documentation/modules/banner.md` corrected**, so that anyone consulting it (per `CLAUDE.md`'s mandatory documentation-first workflow) doesn't wrongly conclude the module needs to be built from scratch.
- As a **maintainer**, I want **feature test coverage for Banner**, so that scheduling, placement, and tenant-scoping behavior are protected from regression.

## Functional Requirements

### Vendor Tenant Resolution Cleanup

**REQ-038-001**: The vendor-guard fallback in `BannerService::resolvedTenantId()` and `User/BannerController.php` must not read a nonexistent `tenant_id` attribute off `VendorAdmin`. Given `routes/vendor-api.php` is currently empty, the dead vendor-guard branch must be removed until a real vendor banner surface is designed with correct dual-scoping (per the constitution's Principle IV pattern already established in Vendor/Brand/Product/Pricing's fixes).
- Acceptance: No code path in `Modules/Banner` reads `->tenant_id` off a `VendorAdmin`-backed guard; `resolvedTenantId()` only resolves `tenant-api`/`user-api`.

### Documented Tenant-Isolation Exception

**REQ-038-002**: The Admin surface's body-sourced `tenant_id` on create/update must be explicitly documented (in code comment and in `documentation/modules/banner.md`) as the sanctioned exception to Principle I, consistent with Admin's platform-wide write capability.
- Acceptance: `documentation/modules/banner.md` and the relevant Service/Request code carry an explicit note explaining why Admin's `tenant_id` is body-sourced and why this is not a tenant-isolation violation.

### Documentation Accuracy

**REQ-038-003**: `documentation/modules/banner.md` must be corrected to reflect the module's actual implementation status (fully implemented, not scaffolded), the real 6-value `tinyInteger` `BannerPlacement` enum, and must either scope out click-tracking as unimplemented/future or note it as a documented gap rather than a claimed MVP feature.
- Acceptance: The doc's status line, placement enum table, and MVP acceptance criteria match the actual code.

### Enum Convention Compliance

**REQ-038-004**: `BannerPlacement` must implement the project's standard enum helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`) alongside or replacing its current custom methods.
- Acceptance: `BannerPlacement` exposes the same helper method set as other audited modules' enums.

### Test Coverage

**REQ-038-005**: The Banner module must have a `Modules/Banner/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD across Admin/Tenant, tenant-scoped read on User surface, placement-based active-banner retrieval, scheduling window edge cases (not-yet-active, expired), and cross-tenant access rejection.
- Acceptance: `php artisan test Modules/Banner` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor-guard `resolvedTenantId()` reads nonexistent `VendorAdmin.tenant_id` — dead but live code path | Constitution Principle I, IV; recurring rollout-wide bug | Critical (latent — currently non-exploitable, but same class as Vendor/Brand/Product/Pricing's Critical findings) |
| Admin body-sourced `tenant_id` has no documented exception to Principle I | Constitution Principle I | High |
| `documentation/modules/banner.md` claims scaffold-only status; module is fully implemented | Documentation accuracy | High |
| Click-tracking documented as MVP acceptance criterion but entirely unimplemented | `documentation/modules/banner.md` | Medium |
| Dead vendor route wiring (`vendor-api.php` registered but empty; no `vendor_acl.php`) | Constitution Principle IV | Medium |
| `BannerPlacement` enum missing standard helper set | Constitution Principle III | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |
| `getActiveForPlacement()` eager-loads all-locale translations, not just active locale | Performance convention | Low |
| Tenant filtering duplicated across Filter/Controller/Service instead of centralized | Constitution Tenant Isolation Mandate | Low |

## Success Criteria

- No code path in the module can resolve `tenant_id` from a nonexistent `VendorAdmin` attribute.
- Admin's body-sourced `tenant_id` exception is documented, not silently divergent from Principle I.
- `documentation/modules/banner.md` accurately reflects implementation status.
- `BannerPlacement` matches the project's standard enum contract.
- `php artisan test Modules/Banner` exists and passes.
- No behavior change to any already-working CRUD, scheduling, placement, or storefront-display functionality.

## Tenant Isolation Rules

- Every `Banner` record belongs to exactly one tenant (`tenant_id`), invisible to other tenants except via Admin's sanctioned cross-tenant write.
- `tenant_id` is never read from the request body for Tenant/User guards — resolved from the authenticated guard.
- The vendor guard currently has no legitimate banner capability; REQ-038-001 removes its broken resolution path rather than attempting to fix a dual-scope design that hasn't been specified.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Banner (`banners`) | Promotional placement with scheduling | Yes (Admin may write cross-tenant) |
| BannerTranslation | Per-locale title/description/CTA | Indirectly (via `banner_id`) |

## Reference Modules

- `Modules/Vendor` (specs/030-vendor-audit), `Modules/Brand` (specs/034-brand-audit), `Modules/Product` (specs/035-product-audit), `Modules/Pricing` (specs/036-pricing-audit) — all fixed the identical `VendorAdmin.tenant_id` bug; REQ-038-001 follows the same removal/fix precedent (removal chosen here since Banner has no real vendor surface to preserve, unlike those modules).
- `Modules/FlashSale` (specs/040-flash-sale-audit, this tier) — confirmed to have correctly avoided this bug by leaving `vendor-api.php` empty with no fallback code at all; Banner should end up in the same clean state after REQ-038-001.

## Documentation Sources

- `documentation/modules/banner.md` (to be corrected per REQ-038-003)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md` Principles I, III, IV, VII

## Edge Cases

- Should the dead `vendor-api.php` route file and `Vendor` controller scaffolding (if any) be deleted entirely, or left as an empty stub for future Phase 2 work? → Resolved in Clarifications.
- What should happen to the undocumented `click`-tracking acceptance criterion — implement a minimal endpoint now, or formally defer it? → Resolved in Clarifications.

## Assumptions

- REQ-038-001 assumes no real vendor-sponsored-banner business requirement exists yet (confirmed — `documentation/modules/banner.md` marks this "Phase 2," not current scope), so removing the broken fallback is safe and doesn't regress any working vendor capability.
- REQ-038-004's enum fix is additive (new methods alongside/replacing custom ones) with no breaking change to existing `values()`/`labels()` call sites, which will be updated to use the new standard methods.

## Dependencies

- **Requires**: None.
- **Enables**: None directly — Banner is a leaf module with no downstream dependents in this tier.

## Out of Scope

- No new vendor-sponsored banner feature — REQ-038-001 removes the broken dead code, it does not design Phase 2 vendor banners.
- No click-tracking implementation — flagged as a documentation gap only (see Edge Cases), not built in this plan unless Clarifications decide otherwise.
- No change to the Admin surface's cross-tenant write capability — confirmed intentional, only its documentation status changes.

## Clarifications

### Session 2026-07-08

- Q: Should the dead `Modules/Banner/routes/vendor-api.php` stub and any vendor-guard fallback code be deleted entirely, or kept as an inert stub for future Phase 2 vendor-banner work? → A: Delete the broken fallback logic from `BannerService`/`User/BannerController`, but keep `routes/vendor-api.php` as an empty stub (matching the pattern already used correctly by `Modules/FlashSale`) so the `RouteServiceProvider` wiring doesn't need to change and a future Phase 2 spec has an obvious, already-registered place to add real vendor routes. Rationale: Convention Over Invention — mirrors FlashSale's already-correct empty-stub pattern in this exact tier.
- Q: Should banner click-tracking be implemented now or formally deferred? → A: Formally defer — update `documentation/modules/banner.md`'s MVP acceptance criteria to move click-tracking to a documented future-phase item rather than building it in this audit-scoped plan, which is about closing compliance gaps, not adding new features. Rationale: matches this rollout's consistent AUDIT-vs-IMPLEMENT boundary (audits close gaps against existing documented behavior, they don't add net-new business capabilities).

## Notes

- Both clarifications were resolved using direct precedent already established in this tier (FlashSale's empty-stub pattern) and the rollout's consistent AUDIT-scope boundary.
