# Brand Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Catalog (Tier 3, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 034
> **Module**: `Modules/Brand/`

## Overview

`Brand` manages tenant-scoped product brand records (translations, logo, website URL, storefront visibility) across Admin/Tenant (read-write) and Vendor/User (read-only) surfaces. Admin/Tenant/User surfaces are correctly layered and scoped. This audit found a **Critical** gap on the Vendor surface: `Vendor\BrandController` resolves its tenant scope by reading `Auth::guard('vendor-api')->user()->tenant_id` — but the `VendorAdmin` model authenticated by that guard has **no `tenant_id` column or attribute at all**. The practical effect is that every Vendor Brand request resolves a `null`/`0` tenant id, meaning `index` returns an empty list and `show` always 404s — the vendor brand-browsing surface is silently non-functional today, not merely insecure. The correct design, per the constitution's dual-scoping rule, is to resolve tenant from a validated `X-Tenant-ID` header checked against an `approved` `tenant_vendors` row — exactly the gap already identified and designed for in `specs/030-vendor-audit` for the Vendor module itself.

## Problem / Current State

- **Entities**: `Brand` (`brands`, tenant-scoped), `BrandTranslation` (`brand_translations`, per-locale name/slug/description, slug auto-generated via `cviebrock/eloquent-sluggable`).
- **Critical — Vendor surface tenant resolution is broken, not just insecure**: `Modules/Brand/App/Http/Controllers/Vendor/BrandController.php` resolves `$tenantId = Auth::guard('vendor-api')->user()?->tenant_id`. `VendorAdmin` (the model this guard authenticates) has no `tenant_id` attribute — confirmed via a repo-wide check of the model. This resolves to `null`, so `index()` filters on a tenant id that matches nothing (empty result) and `show()`'s manual check `(int) $brand->tenant_id !== $this->resolvedTenantId()` fails for every real record (always 404). No vendor can browse brands today via this endpoint.
- **This is the same systemic pattern already flagged in `specs/030-vendor-audit`** (Vendor's own vendor-portal surface had zero dual-scoping) and traces back to a shared root cause: `app/Traits/ResolvesTenantContext.php::resolvedTenantId()` — used by several other modules (Shipping, Inventory, Pricing) — has the identical bug, reading a `tenant_id` attribute from `VendorAdmin` that doesn't exist. That shared-trait-level fix is out of scope for this module-specific audit (flagged separately for a dedicated cross-cutting fix); this spec scopes the correct fix to `Modules/Brand`'s own Vendor controller.
- **High — no per-tenant slug uniqueness constraint**: `brand_translations` only has `unique(brand_id, locale)`. Nothing prevents two different brands in the same tenant from having the identical translated slug, violating the constitution's Principle I requirement that business identifiers (slugs) be unique per tenant.
- **Medium — zero test coverage**: `Modules/Brand/tests` contains only `.gitkeep` placeholders and is absent from root `phpunit.xml`.
- **Low — no `Base{Entity}Resource`**: each surface (`Admin`, `Tenant`, `Vendor`, `User`) defines a full standalone `BrandResource`, duplicating shared field logic instead of following the documented `{Entity}Resource` + `Base{Entity}Resource` pattern.
- **Low — Vendor `show()` masks errors**: a genuine 500-class error inside `show()` is caught and collapsed into a generic 404 response, which could hide operational issues from monitoring (distinct from the correct 404-for-cross-tenant behavior, which is intentional).
- **Confirmed compliant**: Admin/Tenant/User controllers correctly strip/stamp `tenant_id` (never trusted from body on scoped guards); cross-tenant access returns 404 via `requireTenantOwnership()`; FormRequests correctly override `failedValidation()`; ACL keys in `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` match routes; layering (Controller → Service → Repository → Model) is clean; migrations have working `down()`s; `translations` eager-loading avoids N+1.

## Outcome

The Vendor Brand surface resolves tenant scope via a validated `X-Tenant-ID` header checked against an `approved` `tenant_vendors` relationship (mirroring the `030-vendor-audit` middleware design) instead of a nonexistent `VendorAdmin.tenant_id` attribute — vendors can actually browse brands again. Brand slugs are enforced unique per `(tenant_id, locale, slug)`. A shared `BaseBrandResource` removes the four-way duplication. Baseline test coverage exists and runs via `php artisan test Modules/Brand` — with zero behavior regression to the already-correct Admin/Tenant/User CRUD and read paths.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Brand CRUD, dropdown, export, toggle-active | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full Brand CRUD, toggle-active, for own tenant | Own tenant only |
| Vendor Admin | `vendor-api` | Read-only brand list/show — currently broken, should be dual-scoped | Should be: own vendor's approved tenant workspace |
| Customer | `user-api` | Read-only brand list/show (active only) | Own tenant (auto-scoped from guard) |

## User Stories

- As a **Vendor Admin**, I want **the brand list/show endpoints to actually return my tenant workspace's brands**, so that I can browse the catalog I'm approved to sell into, instead of getting an empty list or 404 on every request.
- As a **Tenant Admin**, I want **the system to reject a duplicate brand slug within my tenant**, so that storefront URLs and filters remain unambiguous.
- As a **maintainer**, I want **feature test coverage for Brand**, so that regressions in tenant-scoping and CRUD behavior are caught automatically.
- As a **maintainer**, I want **a shared `BaseBrandResource`**, so that the four surface-specific resources stop duplicating the same field-presentation logic.

## Functional Requirements

### Vendor Tenant Resolution (Critical)

**REQ-034-001**: `Vendor\BrandController` must resolve its active tenant workspace from a validated `X-Tenant-ID` header, checked against an `approved` row in `tenant_vendors` for the authenticated vendor, instead of reading a nonexistent `VendorAdmin.tenant_id` attribute.
- Acceptance: A vendor admin approved for Tenant A, calling the Vendor Brand endpoints with `X-Tenant-ID: A`, sees Tenant A's active brands; a missing, invalid, or non-approved `X-Tenant-ID` returns 404 (not an empty list or a blanket 404 regardless of header, as happens today).

### Per-Tenant Slug Uniqueness

**REQ-034-002**: Brand slug uniqueness must be enforced per `(tenant_id, locale, slug)`, not left unconstrained beyond `(brand_id, locale)`.
- Acceptance: Creating or updating a brand with a translated slug that duplicates another brand's slug in the same tenant and locale is rejected with a 422 validation error; the same slug is allowed across different tenants.

### Resource Consolidation

**REQ-034-003**: A `BaseBrandResource` must be introduced and reused by the Admin/Tenant/Vendor/User `BrandResource` classes for shared fields (id, tenant_id, image/logo URL, website_url, translations, sort_order, is_active).
- Acceptance: Each surface's `BrandResource` extends or composes `BaseBrandResource`; response shape for each surface is unchanged from today.

### Error Handling

**REQ-034-004**: `Vendor\BrandController::show()` must let genuine server errors propagate (or be logged) rather than being silently collapsed into a 404 alongside legitimate cross-tenant/not-found cases.
- Acceptance: A simulated internal error in `show()` surfaces as a 500 with a logged exception, distinguishable from the 404 returned for a genuinely missing or cross-tenant brand.

### Test Coverage

**REQ-034-005**: The Brand module must have a `Modules/Brand/tests/Feature` suite registered in `phpunit.xml`, covering: Admin/Tenant CRUD, per-tenant slug-uniqueness rejection (REQ-034-002), toggle-is-active, and Vendor dual-scoping (REQ-034-001 — approved-tenant success, non-approved/missing-header rejection).
- Acceptance: `php artisan test Modules/Brand` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor Brand surface resolves tenant via a nonexistent `VendorAdmin.tenant_id` — endpoint is non-functional (empty list / always-404) | Constitution Principle IV (NON-NEGOTIABLE dual-scoping) | Critical |
| No per-tenant slug-uniqueness constraint on `brand_translations` | Constitution Principle I | High |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |
| No `Base{Entity}Resource` — four surfaces duplicate `BrandResource` logic | Constitution Principle III | Low |
| `Vendor\BrandController::show()` collapses genuine errors into a generic 404 | Observability convention | Low |

## Success Criteria

- Vendor Brand endpoints return correct, tenant-scoped results for an approved workspace and 404 for a non-approved/missing one — never a blanket empty result regardless of header.
- No two brands in the same tenant and locale can share a slug.
- All four surfaces' `BrandResource` classes share a single `BaseBrandResource` for common fields.
- `php artisan test Modules/Brand` exists and passes.
- No behavior change to any already-working Admin/Tenant/User CRUD, dropdown, export, or toggle-active functionality.

## Tenant Isolation Rules

- Every `Brand` record belongs to exactly one tenant (`tenant_id`), invisible to other tenants except via Admin's cross-tenant view.
- `tenant_id` is never read from the request body for Tenant/User guards — resolved from the authenticated guard's `tenant_id` and stamped by the Service (already correct).
- The Vendor surface must be dual-scoped: `vendor_id` from the JWT AND `tenant_id` from a validated `X-Tenant-ID` header, with the `tenant_vendors` relationship `approved` — this is the gap REQ-034-001 closes.
- Cross-tenant/unapproved-tenant access returns 404, never 403.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Brand (`brands`) | Tenant-scoped brand record | Yes |
| BrandTranslation (`brand_translations`) | Per-locale name/slug/description | Indirectly (via `brand_id`) |

## Reference Modules

- `Modules/Vendor` (specs/030-vendor-audit) — the direct precedent for the dual-scoping fix design (`ResolveVendorTenantMiddleware` reading `X-Tenant-ID`, validating `tenant_vendors.status=approved`); Brand's fix should reuse the same middleware once it exists, or an equivalent resolution call, rather than re-inventing the check.
- `Modules/Category` (specs/033-category-audit) — sibling catalog audit; Category's Vendor/User surfaces correctly derive `tenant_id` from the guard because `User`/other scoped models do carry `tenant_id` — Brand's bug is specific to the Vendor guard's `VendorAdmin` model lacking that column, not a pattern Category shares.

## Documentation Sources

- `documentation/modules/brand.md`
- `documentation/multitenancy.md` (Vendor Multi-Tenancy Special Case, dual-scope rule)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md` Principle I, Principle IV (NON-NEGOTIABLE)
- `specs/030-vendor-audit/spec.md` and `plan.md` (dual-scoping middleware design precedent)

## Edge Cases

- What should happen if a vendor is approved for multiple tenants and omits `X-Tenant-ID` entirely? → Same as Vendor's own spec: 404, not a default-tenant guess (no enumeration, no implicit default).
- Should the dual-scoping middleware be shared code (usable by Brand, Product, and any other module with the same bug) or duplicated per module? → Resolved in Clarifications.

## Assumptions

- REQ-034-001's fix assumes the `ResolveVendorTenantMiddleware` design from `specs/030-vendor-audit` becomes available (either merged from that spec's implementation or independently implemented here as a shared utility) — this spec does not re-derive the dual-scoping mechanism from scratch, only applies it to `Modules/Brand`.
- REQ-034-002's migration is additive (a new unique index), assumed safe because Admin/Tenant creation already goes through the slug-uniqueness expectation informally (per `documentation/modules/brand.md`'s described sluggable behavior) — a pre-migration duplicate-slug audit query should be run before applying the constraint in a real environment (noted for the human `/speckit.implement` step, not automated here).

## Dependencies

- **Requires**: `specs/030-vendor-audit` (dual-scoping middleware design) as the pattern reference; ideally implemented before or alongside this fix so Brand doesn't duplicate the middleware logic.
- **Enables**: Product (035) — Product's Vendor surface has the identical `VendorAdmin.tenant_id` bug (confirmed by this tier's research) and should reuse whichever resolution mechanism Brand/Vendor settle on.

## Out of Scope

- No fix to the shared `app/Traits/ResolvesTenantContext.php` trait itself — flagged separately as a cross-cutting fix affecting Shipping, Inventory, and Pricing, outside this module-specific audit's scope.
- No change to the Admin/Tenant/User surfaces' already-correct tenant scoping.
- No redesign of the sluggable/translation mechanism beyond adding the missing uniqueness constraint.

## Clarifications

### Session 2026-07-08

- Q: Should the vendor dual-scoping resolution logic be a shared, reusable component (e.g. extracted into a trait/middleware usable by Brand, Product, and future modules), or implemented independently inside `Modules/Brand`? → A: Implement it as a middleware inside `Modules/Brand` for this spec's scope (matching the per-module pattern `030-vendor-audit` establishes for `Modules/Vendor`), but write it so the core check (`tenant_vendors` approval lookup for a given `vendor_id`/`tenant_id` pair) is a single extractable method — Product's audit (035) should reference this implementation as precedent rather than re-deriving it, and a future infra cleanup can promote the common logic into a shared trait once 2+ modules have working copies. Rationale: Convention Over Invention — mirrors how `030-vendor-audit` scoped its own fix to `Modules/Vendor` without waiting for a shared abstraction; premature extraction into shared code before a second real implementation exists risks guessing the wrong shared interface.

## Notes

- The Critical finding here is functionally identical in root cause to `030-vendor-audit`'s Critical finding and to a bug in the shared `app/Traits/ResolvesTenantContext.php` (flagged separately, out of scope). This spec fixes Brand's own broken Vendor surface without waiting for that broader cleanup.
