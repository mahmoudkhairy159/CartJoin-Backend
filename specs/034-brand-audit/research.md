# Phase 0 Research: Brand Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: `ResolveVendorTenantMiddleware` for `Modules/Brand`, mirroring `030-vendor-audit`

- **Rationale**: `030-vendor-audit` already designed the correct mechanism (read `X-Tenant-ID`, validate an `approved` `tenant_vendors` row for `(vendor_id, tenant_id)`, 404 if absent, merge the resolved `tenant_id` into the request). Brand's Vendor controller has the identical class of bug (wrong tenant-resolution source), so reusing the design — implemented as its own middleware per Clarifications rather than waiting for a shared extraction — is the direct, low-risk fix.
- **Alternatives considered**: Wait for a shared/root-level fix to `app/Traits/ResolvesTenantContext.php` before fixing Brand (rejected — that shared-trait fix is flagged as its own cross-cutting task, and Brand's Vendor surface is completely non-functional today, so waiting leaves a confirmed broken endpoint live longer than necessary).

## Decision: Root cause confirmed — `VendorAdmin` has no `tenant_id`, by design

- **Rationale**: Per `documentation/multitenancy.md`'s "Vendor Multi-Tenancy Special Case," a vendor (and its `VendorAdmin` accounts) can belong to multiple tenants — there is no single "the" tenant_id to store on the model. The correct per-request scope is the *workspace* selected via `X-Tenant-ID`, not a static attribute. This confirms the bug is a resolution-logic error, not a missing migration/column.
- **Alternatives considered**: Add a `tenant_id` column to `VendorAdmin` (rejected — contradicts the documented multi-tenant vendor design; a vendor admin's active tenant is a per-request choice, not a fixed attribute).

## Decision: Slug uniqueness enforced via a new unique index scoped through `brands.tenant_id`

- **Rationale**: `brand_translations` has no `tenant_id` column today (mirrors Category's `category_translations` design, where the tenant scope lives on the parent `categories` table). The Category precedent (specs/033-category-audit) enforces slug uniqueness at the FormRequest validation layer via a custom rule querying both tables, rather than a database-level constraint spanning a join — Brand should follow the same precedent for consistency, rather than denormalizing `tenant_id` onto `brand_translations` for a single unique index.
- **Alternatives considered**: Denormalize `tenant_id` onto `brand_translations` for a direct composite unique index (rejected — Category's precedent of a FormRequest-layer check achieves the same guarantee without a schema change or data-migration risk; Convention Over Invention favors matching the sibling catalog module's existing approach).

## Decision: `BaseBrandResource` extracted for shared fields

- **Rationale**: Same reasoning as Category's `BaseCategoryResource` (specs/033-category-audit) — pure refactor, no response-shape change, closes a Convention Over Invention gap shared across catalog modules.
- **Alternatives considered**: None; direct precedent from the same tier.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Admin/Tenant/User tenant scoping** — confirmed correct; `tenant_id` never trusted from body, cross-tenant access returns 404.
- **ACL configuration completeness** — confirmed `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` cover every permission key used.
- **Translations eager-loading** — confirmed no N+1 on brand name/description display.
- **Migration `down()` correctness** — confirmed all existing migrations reverse cleanly.
