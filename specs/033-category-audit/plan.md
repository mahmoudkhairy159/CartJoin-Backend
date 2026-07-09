# Implementation Plan: Category Module — Compliance Audit

**Branch**: `033-category-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/033-category-audit/spec.md`

## Summary

Category's Admin/Tenant/Vendor/User surfaces are functionally sound with no Critical tenant-isolation or RBAC gaps. This plan centralizes tenant scoping for single-record reads/toggle into the Repository layer, closes a cross-tenant `parent_id` validation gap, enforces the documented 5-level nesting limit, consolidates the four duplicated `CategoryResource` classes behind a shared `BaseCategoryResource`, fixes/adopts the dead `listForDropdown()` method, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. No schema change required — nesting-depth and parent-tenant checks are validation/query-layer fixes, not new columns.

**Testing**: PHPUnit feature tests under `Modules/Category/tests/Feature`, registered in `phpunit.xml`; covers CRUD, tree, nesting-depth rejection, cross-tenant parent rejection, toggle-is-active, and read-only Vendor/User scoping.

**Target Platform**: Existing Laravel API, all four surfaces (Admin/Tenant/Vendor/User).

**Performance Goals**: REQ-033-005 eliminates a latent N+1 in `listForDropdown()`; no other performance target changes.

**Constraints**: Zero behavior regression for already-correct CRUD, tree, translation, export, and toggle-active functionality across all four surfaces.

**Scale/Scope**: Single module, 6 requirements (0 Critical, 2 High, 2 Medium-severity fixes, 1 dead-code cleanup, 1 test-coverage requirement).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-033-001 (repository centralization) and REQ-033-002 (cross-tenant parent rejection) directly close the two gaps found; neither is a NON-NEGOTIABLE-severity break today (no confirmed cross-tenant data leak — the current per-controller checks happen to be exhaustive), but the Tenant Isolation Mandate requires closing exactly this kind of duplicated-manual-check pattern.
- **Principle II (Module-First Architecture)** — PASS; layering already correct, no bypass introduced by any fix.
- **Principle III (Convention Over Invention)** — REQ-033-004 (BaseCategoryResource) brings the module into line with the documented `{Entity}Resource` + `Base{Entity}Resource` + `{Entity}Collection` pattern already used elsewhere.
- **Principle IV (Layered Guards and RBAC)** — PASS; ACL configs already complete and correct, no gap found.
- **Principle V (Migration Discipline)** — No new migration required for this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-033-006 brings this into compliance; zero existing coverage today.

No violations requiring Complexity Tracking justification — no NON-NEGOTIABLE (Principle I/II/IV) gate concern is open; the gaps found are hygiene/completeness issues, not active exploits.

## Project Structure

### Documentation (this feature)

```text
specs/033-category-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Category/
├── App/
│   ├── Http/
│   │   ├── Controllers/{Tenant,Vendor,User}/CategoryController.php  # MODIFIED — delegate to repository-level tenant scoping (REQ-033-001)
│   │   └── Requests/Admin/Category/{Store,Update}CategoryRequest.php  # MODIFIED — parent_id tenant + depth validation (REQ-033-002, REQ-033-003)
│   ├── Services/CategoryService.php  # MODIFIED — depth-check helper (REQ-033-003)
│   ├── Repositories/CategoryRepository.php  # MODIFIED — findOneByIdForTenant, fixed listForDropdown (REQ-033-001, REQ-033-005)
│   └── resources/
│       ├── BaseCategoryResource.php  # NEW — REQ-033-004
│       └── {Admin,Tenant,Vendor,User}/Category/CategoryResource.php  # MODIFIED — extend/compose BaseCategoryResource
└── tests/Feature/  # NEW — CategoryControllerTest, CategoryTreeTest, CategoryTenantScopingTest
```

**Structure Decision**: No new migration, no new middleware. All changes are within existing Service/Repository/Resource layers — one new shared resource class, one new repository method, two validation additions.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
