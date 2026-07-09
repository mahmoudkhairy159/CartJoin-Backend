# Faqs Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 039
> **Module**: `Modules/Faqs/`

## Overview

`Faqs` manages tenant-scoped FAQ entries grouped into categories, with multilingual translations, ordering, and read surfaces across Admin (global), Tenant (own-tenant CRUD), Vendor (read-only), and User (read-only) surfaces. `documentation/modules/category.md` cites Faqs as a "layering mirror" reference module, and this audit confirms the Controller→Service→Repository→Model layering itself is genuinely clean. However, the reputation glosses over a real tenant-isolation gap: a Tenant Admin can attach a FAQ to a category belonging to a different tenant, plus a schema-drift bug that would crash on `updated_by` stamping, a missing vendor ACL layer, and zero test coverage.

## Problem / Current State

- **Entities**: `Faq` (`faqs`, `tenant_id`, `faq_category_id`), `FaqCategory` (`faq_categories`, `tenant_id`), both with translations.
- **Cross-tenant category linkage**: `Tenant/Faq/{Store,Update}FaqRequest.php` validates `faq_category_id` only with `exists:faq_categories,id` — no tenant scoping — even though FAQ category IDs are global and sequential. A Tenant Admin can attach their FAQ to a category owned by a different tenant; the service/repository never re-validates tenant ownership before persisting, and subsequent `show`/`index` responses eager-load and expose the other tenant's category name/slug via `faqCategory.translations`.
- **Schema drift crash risk**: `Faq.php`'s `$fillable` includes `updated_by_id`/`updated_by_type`, but the `faqs` migration only creates `nullableMorphs('created_by')` — no `updated_by_id`/`updated_by_type` columns exist at all. Any future code path that mass-assigns those keys (e.g. an observer following the `TracksUserActionsTrait` pattern used elsewhere) will throw a SQL "unknown column" error. The identical gap exists on `FaqCategory.php` against its migration.
- **Missing vendor authorization layer**: `Modules/Faqs` has a live `Vendor/FaqController`/`Vendor/FaqCategoryController` surface, but only `config/acl.php` and `config/tenant_acl.php` exist — no `config/vendor_acl.php`. In practice the Vendor controllers don't call any `vendorPermission:` middleware at all (only `auth:vendor-api`) — any authenticated vendor admin, regardless of granted permissions, can call the read-only vendor FAQ endpoints. This violates the constitution's "no endpoint ships without a guard AND a permission check" rule (Principle IV), not just the missing-config-file issue.
- **Weak error handling**: `Vendor/FaqController::index()`/`show()` use a generic `catch (\Exception $e)` that collapses genuine 500-class errors into a 404 or an unlogged 500, masking real operational failures (e.g. DB connection errors) as "not found."
- **Zero test coverage**; `Modules/Faqs/tests` contains only `.gitkeep`, and the module is absent from root `phpunit.xml`.
- **Confirmed compliant**: layering (the "mirror" reputation is fair for this), `ApiResponseTrait` envelope, `failedValidation()` overrides, `reorder`'s CASE-WHEN SQL (tenant-checked on Tenant surface), migration `down()`s, Admin/Tenant ACL key completeness.

## Outcome

Tenant FAQ-category assignment is validated against the requesting tenant; the `updated_by_id`/`updated_by_type` schema drift is resolved (either add the missing columns or remove the dead `$fillable` entries, decided in Clarifications); a real `config/vendor_acl.php` ships and the Vendor controllers gate on `vendorPermission:` middleware; the generic exception-swallowing on the Vendor surface is replaced with a real not-found check and proper 500 logging; baseline test coverage exists — zero behavior regression to already-correct CRUD, ordering, and translation behavior.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full FAQ/FAQCategory CRUD across tenants | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full FAQ/FAQCategory CRUD, reorder, for own tenant | Own tenant only |
| Vendor Admin | `vendor-api` | Read-only FAQ/FAQCategory (to gain real permission-key gating) | Own tenant (auto-scoped) |
| Customer | `user-api` | Read-only active FAQs | Own tenant (auto-scoped) |

## User Stories

- As a **Tenant Admin**, I want **the system to reject a `faq_category_id` from a different tenant**, so that I can't accidentally attach my FAQ to another tenant's category and leak its name/slug in my responses.
- As a **maintainer**, I want **`$fillable` to match the actual schema**, so that a future observer or mass-assignment doesn't crash on a nonexistent column.
- As a **maintainer**, I want **the Vendor FAQ surface to actually enforce permission keys**, so that "any authenticated vendor can do anything" isn't the de facto authorization model.
- As a **maintainer**, I want **feature test coverage for Faqs**, so that the layering this module is cited as an example of stays correct under change.

## Functional Requirements

### Cross-Tenant Category Rejection

**REQ-039-001**: Tenant create/update validation for `faq_category_id` must confirm the referenced category belongs to the requesting tenant.
- Acceptance: A Tenant Admin request that sets `faq_category_id` to a category from a different tenant is rejected with a 422 validation error.

### Schema Drift Resolution

**REQ-039-002**: `Faq`/`FaqCategory` models' `$fillable` must match their actual migrated schema — either the migrations gain `updated_by_id`/`updated_by_type` morph columns (matching `TracksUserActionsTrait` convention used elsewhere), or the dead `$fillable` entries are removed if update-tracking isn't actually needed for FAQs.
- Acceptance: No `$fillable` attribute references a column that doesn't exist in the migrated schema.

### Vendor Authorization Layer

**REQ-039-003**: `Modules/Faqs/config/vendor_acl.php` must be created, registering the vendor-surface permission keys (`faqs.show`, `faq-categories.show`, or equivalent read-only keys), and the Vendor controllers must gate on `vendorPermission:` middleware in addition to `auth:vendor-api`.
- Acceptance: An authenticated vendor admin without the relevant permission key is rejected; one with the key succeeds.

### Error Handling Correction

**REQ-039-004**: `Vendor/FaqController`'s generic `catch (\Exception $e)` blocks must be replaced with an explicit not-found check (404) and proper exception logging for genuine 500-class errors, distinguishing the two cases.
- Acceptance: A missing FAQ ID returns 404; a genuine server error (e.g. simulated DB failure) returns 500 and is logged, not silently mapped to 404.

### Test Coverage

**REQ-039-005**: The Faqs module must have a `Modules/Faqs/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD across Admin/Tenant, cross-tenant category rejection (REQ-039-001), reorder, vendor permission-gating (REQ-039-003), and read-only Vendor/User access scoped to the authenticated account's tenant.
- Acceptance: `php artisan test Modules/Faqs` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Tenant `faq_category_id` validation has no tenant constraint — cross-tenant category linkage possible | Constitution Principle I | Critical |
| `$fillable` references `updated_by_id`/`updated_by_type` columns that don't exist in the migration | Schema/migration discipline (Principle V) | High |
| No `config/vendor_acl.php`; Vendor controllers call no `vendorPermission:` middleware at all | Constitution Principle IV | High |
| Generic exception handling on Vendor surface conflates 404 and 500 | Constitution Principle VII (observability) | Low |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |

## Success Criteria

- No cross-tenant FAQ-category linkage is possible via the Tenant surface.
- `Faq`/`FaqCategory` models' `$fillable` matches their actual schema exactly.
- Every vendor-surface permission key appears in a real `vendor_acl.php` and is actually enforced by middleware.
- Vendor-surface errors correctly distinguish 404 from 500, with 500s logged.
- `php artisan test Modules/Faqs` exists and passes.
- No behavior change to any already-working CRUD, reorder, or translation functionality.

## Tenant Isolation Rules

- Every `Faq`/`FaqCategory` record belongs to exactly one tenant, invisible to other tenants except via Admin's cross-tenant view.
- `tenant_id` is never read from the request body for Tenant/Vendor/User guards.
- A FAQ's `faq_category_id` must reference a category in the same tenant (REQ-039-001 closes the current gap) — this exact pattern (cross-tenant parent/category linkage) was also found and fixed in Category's own audit this tier (specs/033-category-audit), confirming it's a recurring class of bug worth checking in any module with a self-referential or category-linking foreign key.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Faq (`faqs`) | FAQ entry linked to a category | Yes |
| FaqCategory (`faq_categories`) | FAQ grouping | Yes |

## Reference Modules

- `Modules/Category` (specs/033-category-audit) — identical cross-tenant-parent-linkage bug class and fix pattern (add a tenant constraint to the `exists` validation rule).
- `Modules/Vendor` (specs/030-vendor-audit), `Modules/VendorAdmin` (specs/031-vendor-admin-audit) — precedent for what a complete `vendor_acl.php` + `vendorPermission:` middleware wiring looks like.

## Documentation Sources

- `documentation/modules/faqs.md`
- `documentation/modules/category.md` (cites Faqs as a layering reference — this audit verifies that claim)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md` Principles I, IV, V, VII

## Edge Cases

- Should `updated_by` tracking be added (new migration columns) or removed (drop the dead `$fillable` entries)? → Resolved in Clarifications.
- What permission keys should the new `vendor_acl.php` define — matching the existing `tenant_acl.php` naming, or a reduced read-only subset? → Resolved in Clarifications.

## Assumptions

- REQ-039-001's fix mirrors Category's (033) exact approach: add `->where('tenant_id', $tenantId)` to the existing `exists` validation rule.
- REQ-039-004's logging uses the project's standard Laravel logging channel, no new observability tooling introduced.

## Dependencies

- **Requires**: Category (033) — direct precedent for REQ-039-001's fix pattern.
- **Enables**: None directly.

## Out of Scope

- No change to the Admin surface's cross-tenant capability — confirmed intentional.
- No redesign of the FAQ/FAQCategory relationship model (still a simple foreign key, not adjacency-list).
- No new vendor-facing write capability — Vendor surface stays read-only, only gains proper permission gating.

## Clarifications

### Session 2026-07-08

- Q: Should `updated_by_id`/`updated_by_type` be added as real migration columns, or should the dead `$fillable` entries be removed? → A: Add the columns via a new migration, matching the `TracksUserActionsTrait` convention already used by other audited modules (e.g. `User`) — FAQs are admin/tenant-managed content where "who last edited this" is a reasonable and expected audit trail, consistent with the platform-wide pattern, rather than an anomaly specific to this module. Rationale: Convention Over Invention — removing the fillable entries would just mean this module diverges from an otherwise-universal tracking pattern for no documented reason.
- Q: Should the new `vendor_acl.php` define distinct read-only permission keys, or reuse `tenant_acl.php`'s existing keys? → A: Define distinct vendor-scoped keys (`faqs.show`, `faq-categories.show`) in the new `vendor_acl.php`, matching the project convention that each surface's ACL config is independently owned even when the underlying capability (read access) is conceptually similar to another surface — mirrors how Category's Vendor/User surfaces are guard-only by design, except here Faqs' Vendor surface needs actual permission keys since (per REQ-039-003) it must gate on `vendorPermission:` middleware, unlike Category's Vendor surface which was confirmed correctly guard-only.

## Notes

- The `updated_by` decision follows the platform-wide `TracksUserActionsTrait` convention rather than introducing a per-module exception. The vendor ACL key decision follows each-surface-owns-its-config convention already established across this rollout (Vendor's own audit, specs/030).
