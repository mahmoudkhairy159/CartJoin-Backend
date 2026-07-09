# Category Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Catalog (Tier 3, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 033
> **Module**: `Modules/Category/`

## Overview

`Category` manages tenant-scoped product category trees (adjacency-list via `parent_id`) with multilingual translations, media, storefront visibility, and display ordering, across Admin/Tenant (read-write) and Vendor/User (read-only) surfaces. Confirmed via full code read: the module is functionally sound and the most severe tenant-isolation and RBAC failures found elsewhere in this rollout (missing dual-scoping, missing ACL registries) are **absent** here. The gaps found are architectural-hygiene and completeness issues: tenant scoping is enforced ad hoc in three separate controllers instead of centralized at the repository layer, an admin can link a category's `parent_id` across tenants, the documented "5 levels of nesting" business rule is unenforced, and the module has zero test coverage.

## Problem / Current State

- **Entities**: `Category` (`categories`, adjacency-list self-reference via `parent_id`), `CategoryTranslation` (`category_translations`, name/slug/meta/description per locale).
- **Repository-level tenant scoping gap**: `CategoryRepository::toggleIsActive()` and the inherited `findOneById`/`getOneById` query by `id` alone, with no `tenant_id` filter. Today this is safe only because each of the three scoped surfaces (Tenant, Vendor, User) re-implements its own manual tenant check in the controller before delegating — the same check duplicated three times rather than centralized, exactly the pattern the constitution's Tenant Isolation Mandate says to close.
- **Cross-tenant parent linkage**: `Admin/Category/UpdateCategoryRequest` validates `parent_id` only with `Rule::exists('categories','id')->whereNot('id', $categoryId)` — no `tenant_id` constraint — even though `tenant_id` is already computed in the request. An admin can set a category's parent to a category belonging to a different tenant, corrupting the adjacency tree and violating the documented invariant that "parent must belong to the same tenant" (`documentation/modules/category.md`).
- **Unenforced business rule**: `documentation/business-rules.md` states category trees support "up to 5 levels of nesting," but no code (`Category` model, `CategoryService`, `CategoryRepository`, either FormRequest) enforces any depth limit; `childrenRecursive()`/`activeChildrenRecursive()` traverse unbounded depth.
- **Resource pattern deviation**: no `Base{Entity}Resource` exists for Category — each of the four surfaces (`Admin`, `Tenant`, `Vendor`, `User`) defines a full standalone `CategoryResource` with duplicated `children`/`translations` presentation logic, instead of the mandated `{Entity}Resource` + `Base{Entity}Resource` + `{Entity}Collection` pattern.
- **Dead code with a latent N+1**: `CategoryRepository::listForDropdown()` selects columns without eager-loading `translations`, yet is unreferenced by any controller (both Admin and Tenant bypass it via `getAll()` directly) — dead code that would N+1 the moment something calls it.
- **Zero test coverage**; `Modules/Category/tests` contains only `.gitkeep` placeholders, and the module is absent from root `phpunit.xml`.
- **Confirmed compliant**: layering (Controller → Service → Repository → Model), `ApiResponseTrait` envelope, `failedValidation()` overrides via `BaseFormRequest`, slug uniqueness scoped per `(tenant_id, locale, slug)`, `tenant_id` never read from body for tenant/user/vendor guards, cross-tenant access returns 404 (not 403) via `requireTenantOwnership()`/manual checks, migrations have working `down()`s, ACL keys match `config/acl.php`/`tenant_acl.php` (Vendor/User surfaces are correctly read-only/guard-only with no ACL keys needed).

## Outcome

Tenant scoping for single-record reads (`findOneById`, `toggleIsActive`) is centralized in the Repository layer instead of duplicated per-controller; admin parent-category assignment is validated against the target category's `tenant_id`; the documented nesting-depth limit is enforced at the Service layer; the dead, N+1-prone `listForDropdown()` is either fixed (eager-load `translations`) or removed; a shared `BaseCategoryResource` eliminates the four-way duplication; baseline test coverage exists and runs via `php artisan test Modules/Category` — with zero behavior regression to the already-correct CRUD, tree, translation, and read-only surfaces.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Category CRUD, tree, export, toggle-active, cross-tenant parent assignment (to be fixed) | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full Category CRUD, tree, toggle-active, for own tenant | Own tenant only |
| Vendor Admin | `vendor-api` | Read-only category list/tree/show | Own tenant (auto-scoped from guard) |
| Customer | `user-api` | Read-only category list/tree/show (active only) | Own tenant (auto-scoped from guard) |

## User Stories

- As a **maintainer**, I want **tenant scoping for single-record category lookups centralized in the Repository**, so that a future caller (new controller, new guard) can't accidentally skip the tenant check the way the current pattern makes easy to forget.
- As a **Platform Admin**, I want **the system to reject a `parent_id` from a different tenant**, so that I can't accidentally corrupt a tenant's category tree by cross-linking it to another tenant's category.
- As a **Tenant Admin**, I want **the documented 5-level nesting limit actually enforced**, so that the category tree stays navigable and doesn't silently degrade storefront performance.
- As a **maintainer**, I want **a shared `BaseCategoryResource`**, so that the four surface-specific resources stop duplicating the same `children`/`translations` presentation logic.
- As a **maintainer**, I want **feature test coverage for Category**, so that regressions in tree/translation/tenant-scoping behavior are caught automatically.

## Functional Requirements

### Repository-Level Tenant Scoping

**REQ-033-001**: `CategoryRepository` must expose a tenant-scoped single-record lookup (e.g. `findOneByIdForTenant(int $id, int $tenantId)`) used by `toggleIsActive()` and by the Tenant/Vendor/User controllers, replacing the current per-controller manual-check pattern.
- Acceptance: A Tenant/Vendor/User request for a category belonging to another tenant returns 404 even if a future code path forgets to add its own manual check, because the repository method itself enforces the filter.

### Cross-Tenant Parent Assignment

**REQ-033-002**: Admin create/update validation for `parent_id` must confirm the referenced category belongs to the same `tenant_id` supplied in the request (or, for update, the same tenant as the category being updated).
- Acceptance: An admin request that sets `parent_id` to a category from a different tenant is rejected with a 422 validation error, not silently accepted.

### Nesting Depth Enforcement

**REQ-033-003**: Category creation/update must reject a `parent_id` whose depth would exceed the documented maximum nesting level (5).
- Acceptance: Attempting to create a 6th-level child category returns a validation error; a 5th-level child is accepted.

### Resource Consolidation

**REQ-033-004**: A `BaseCategoryResource` must be introduced and reused by the Admin/Tenant/Vendor/User `CategoryResource` classes for shared fields (id, tenant_id, parent, image/icon URLs, translations, sort_order, is_active), consistent with the project's documented resource pattern.
- Acceptance: Each surface's `CategoryResource` extends or composes `BaseCategoryResource` rather than redefining shared fields independently; response shape for each surface is unchanged from today.

### Dead Code Cleanup

**REQ-033-005**: `CategoryRepository::listForDropdown()` must either be wired to eager-load `translations` and be adopted by the Admin/Tenant dropdown endpoints, or be removed if genuinely unused, so no dead N+1-prone method remains.
- Acceptance: `listForDropdown()` either eager-loads `translations` and is the method actually called by `list-dropdown` endpoints, or no longer exists in the codebase.

### Test Coverage

**REQ-033-006**: The Category module must have a `Modules/Category/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD across Admin/Tenant, tree endpoint (including nesting-depth enforcement from REQ-033-003), cross-tenant parent rejection (REQ-033-002), toggle-is-active, and read-only Vendor/User access scoped to the authenticated account's tenant.
- Acceptance: `php artisan test Modules/Category` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Tenant scoping for single-record reads/toggle duplicated per-controller instead of centralized in the Repository | Constitution Tenant Isolation Mandate; Principle I | High |
| Admin `parent_id` validation has no tenant constraint — allows cross-tenant parent linkage | `documentation/modules/category.md` documented invariant; Principle I | High |
| Documented 5-level nesting limit is unenforced anywhere in code | `documentation/business-rules.md` | Medium |
| No `Base{Entity}Resource` — four surfaces duplicate `CategoryResource` logic | Constitution Principle III (Convention Over Invention) | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |
| `listForDropdown()` is dead code with a latent N+1 (no `translations` eager-load) | Performance convention | Low |
| `childrenRecursive()`/`activeChildrenRecursive()` have no depth/breadth guard (compounds the nesting-limit gap) | Performance convention | Low |

## Success Criteria

- No cross-tenant category read, toggle, or parent-linkage is possible via any surface or code path, including future ones added without re-implementing a manual check.
- Categories cannot be created/updated beyond the documented 5-level nesting limit.
- All four surfaces' `CategoryResource` classes share a single `BaseCategoryResource` for common fields.
- No dead, N+1-prone repository method remains.
- `php artisan test Modules/Category` exists and passes.
- No behavior change to any already-working CRUD, tree, translation, export, or toggle-active functionality.

## Tenant Isolation Rules

- Every `Category` record belongs to exactly one tenant (`tenant_id`), invisible to other tenants except via Admin's cross-tenant view.
- `tenant_id` is never read from the request body for Tenant/Vendor/User guards — resolved from the authenticated guard's `tenant_id` and stamped by the Service.
- Cross-tenant access returns 404, never 403 (already correct; REQ-033-001 makes this guarantee structural rather than per-controller).
- A category's `parent_id` must reference a category in the same tenant (REQ-033-002 closes the current gap).

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Category (`categories`) | Adjacency-list tree node | Yes |
| CategoryTranslation (`category_translations`) | Per-locale name/slug/meta/description | Indirectly (via `category_id`) |

## Reference Modules

- `Modules/Tenant` (specs/027-tenant-audit) — `requireTenantOwnership()` pattern already used correctly by Category's Tenant controller; the centralization fix (REQ-033-001) should follow the same 404-not-403 contract.
- `Modules/Area` (specs/023-area-audit) — closest sibling for adjacency-tree-like hierarchical data; check its audit for any precedent on depth-limit enforcement patterns.
- `Modules/Faqs` — cited in `documentation/modules/category.md` as a layering mirror; confirm its resource pattern if a `Base{Entity}Resource` precedent exists there.

## Documentation Sources

- `documentation/modules/category.md`
- `documentation/business-rules.md` (category nesting-depth rule)
- `documentation/api-reference.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md` Principles I, III, VII and the Tenant Isolation Mandate

## Edge Cases

- What should happen when an admin attempts to move a category to a new parent that would make the tree exceed 5 levels for *some* descendant (not the moved node itself, if it has children)? → Resolved in Clarifications.
- Should `listForDropdown()` be fixed or removed? → Resolved in Clarifications.

## Assumptions

- REQ-033-003's depth limit is checked by counting ancestors of the target `parent_id` at write time (not recomputed continuously), matching the adjacency-list model's existing traversal helpers.
- REQ-033-001's centralization is additive (new repository method), not a rewrite of the existing three controllers' overall flow — controllers still call through the Service, just via a tenant-scoped repository method underneath.

## Dependencies

- **Requires**: None — Category has no unresolved cross-module dependency from Tier 1/2.
- **Enables**: Brand (034), Product (035) — Product's category assignment should reuse Category's (fixed) tenant-scoped lookup pattern rather than re-introducing the same duplicated-check anti-pattern.

## Out of Scope

- No change to the adjacency-list hierarchy approach (no closure table / nested set migration).
- No change to the Vendor/User read-only surfaces' guard-only (no ACL key) design — confirmed correct as-is.
- No change to slug-uniqueness validation — confirmed already correctly scoped per `(tenant_id, locale, slug)`.

## Clarifications

### Session 2026-07-08

- Q: When an admin moves a category to a new parent, should the 5-level nesting check consider only the moved node's new depth, or also the deepest existing descendant under it? → A: Consider the deepest descendant — compute the moved subtree's existing max depth (already materialized via `childrenRecursive()`) and reject the move if `new_parent_depth + subtree_max_depth > 5`. Rationale: checking only the moved node's own depth would let an admin silently push a subtree past the documented limit if that subtree already has children, defeating the rule's purpose.
- Q: Should `CategoryRepository::listForDropdown()` be fixed (eager-load `translations`, and adopt it in the dropdown endpoints) or removed? → A: Fix and adopt it. Rationale: Convention Over Invention — the method already exists with the right shape and a sensible name matching the `list-dropdown` endpoints it should back; removing it would just mean re-adding equivalent logic later, whereas the current `getAll()`-based dropdown calls do more work than necessary (full filter/pagination pipeline for what should be a lightweight id+name list).

## Notes

- Both clarifications above were resolved using in-spec engineering judgment (deepest-descendant depth math; convention reuse over deletion), consistent with how this rollout has resolved low-ambiguity design questions in prior tiers.
