# Tenant Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 027
> **Module**: `Modules/Tenant/`

## Overview

`Tenant` owns platform tenants and their branches (Branch is a sub-domain of Tenant, not a separate module), serving admin CRUD, tenant self-service, and public branch browsing. Confirmed via full code read: the module's real tenant-resolution mechanism (`app/Traits/ResolvesTenantContext.php`, guard-based) is sound and matches the constitution's "manual filtering, no global scope yet" design — but `documentation/modules/tenant.md`, `documentation/multitenancy.md`, and `documentation/workflows/tenant-management.md` describe a `stancl/tenancy`-based implementation (domains, `HasDomains`, `status` lifecycle) that **does not exist in code at all**. This audit also found two routes that call nonexistent controller methods (guaranteed runtime 500), a public endpoint that leaks cross-tenant branch data with no scoping, and a FormRequest bug that reads a route parameter via the wrong Laravel API. These are the priority fixes.

## Problem / Current State

- **Entities**: `Tenant` (+ `TenantTranslation`), `TenantBranch` (+ `TenantBranchTranslation`), `BranchAddress` (1:1 with branch), `BranchVendorAccess`, `TenantSetting`. `Tenant.code` is auto-generated/uniquified in `TenantObserver::creating()`. Lifecycle is a single `is_active` boolean — there is no `status` state machine, no `domain`/`subdomain` column, and no `stancl/tenancy` dependency in `composer.json`.
- **Actual tenant resolution**: `app/Traits/ResolvesTenantContext.php` reads `Auth::guard($guard)->user()->tenant_id` for `tenant-api`/`vendor-api`/`user-api`; Admin is cross-tenant by design. This is the real, working mechanism — not the documented `stancl/tenancy` integration, which was never built.
- **Layering, envelope, filters, enums, translatable, migrations**: all confirmed compliant (see "What's Correct" below).
- **Broken routes**: `tenant-api.php:31-32` registers `GET /dealer-platform/tenants` and `GET /dealer-platform/tenants/{id}` pointing at `showOtherTenants`/`showOtherTenant` — neither method exists on `TenantController`. Any request 500s.
- **Cross-tenant leak**: the public `user-api` `TenantBranchController::index()`/`show()` apply no tenant scoping — any unauthenticated client can list or fetch any tenant's branches by ID, unlike the `tenant-api` surface which correctly force-merges `tenant_id`.
- **Broken FormRequest**: `Admin/TenantBranch/UpdateTenantBranchRequest.php:21,23` and its Tenant-guard sibling use `request('id')` (reads body/query only, never route path segments) instead of `$this->route('id')` — `TenantBranch::findOrFail(request('id'))` throws an unhandled exception on virtually every branch update.

## Outcome

`Tenant` module documentation corrected to describe the actual (guard-based) tenant-resolution mechanism; both broken routes fixed or removed; public branch browsing correctly tenant-scoped with 404 for nonexistent/cross-tenant IDs; the FormRequest route-parameter bug fixed on both guards; Service interfaces completed to match actual usage; baseline test coverage established — zero behavior regression for every already-correct admin/tenant-self-service flow.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Tenant + Branch CRUD, import/export | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Manage own tenant profile, working hours, owners, own branches | Own tenant only |
| Guest/Customer | `user-api` | Browse branches (read-only) | Should be scoped to a requested tenant, currently unscoped (gap) |

## User Stories

- As a **maintainer**, I want **`documentation/modules/tenant.md` and `documentation/multitenancy.md` to describe the actual guard-based tenant-resolution mechanism**, so that future engineers don't build against a `stancl/tenancy` API that was never implemented.
- As a **Tenant Admin**, I want **the "other tenants" dealer-platform endpoints to either work or be removed**, so that documented endpoints don't 500 in production.
- As a **Guest**, I want **branch browsing to only ever show one tenant's branches at a time (scoped by an explicit tenant identifier), never every tenant's branches at once**, so that competing businesses' branch data isn't exposed in bulk.
- As a **Tenant Admin**, I want **updating a branch to actually work**, so that the FormRequest bug doesn't throw an unhandled exception on every update attempt.
- As a **maintainer**, I want **Service interfaces to declare every method the Controller calls**, so that the interface contract is trustworthy.

## Functional Requirements

### Documentation Accuracy

**REQ-027-001**: `documentation/modules/tenant.md`, `documentation/multitenancy.md`, and `documentation/workflows/tenant-management.md` must describe the actual guard-based tenant-resolution mechanism (`ResolvesTenantContext` trait, `is_active` boolean lifecycle, no domains) instead of the undeployed `stancl/tenancy` design.
- Acceptance: The three docs no longer reference `HasDomains`, `BelongsToTenant` auto-scoping, `InitializeTenancyByDomainOrSubdomain` middleware, or a `status` = suspended/active field that doesn't exist in the schema.

### Broken Route Fix

**REQ-027-002**: The `dealer-platform/tenants` and `dealer-platform/tenants/{id}` routes on the `tenant-api` surface must either be implemented (add the missing `showOtherTenants`/`showOtherTenant` controller methods) or removed if the "browse other tenants" capability is not an intended feature.
- Acceptance: No route in `Modules/Tenant/routes/*.php` points at a nonexistent controller method; both routes return a real response (200 with data, or are removed and return 404 for being undefined).

### Public Branch Endpoint Tenant Scoping

**REQ-027-003**: The public (`user-api`) branch list and show endpoints must require and enforce a tenant identifier, returning only that tenant's branches, and must return 404 (not empty/other-tenant data) for a branch ID that doesn't belong to the requested tenant.
- Acceptance: `GET /api/user/v1/tenant-branches` without a tenant identifier is rejected (422) or scoped to a resolved default, never returns branches from more than one tenant; `GET /api/user/v1/tenant-branches/{id}` for a branch belonging to a different tenant than the one in context returns 404.

### FormRequest Route Parameter Fix

**REQ-027-004**: `UpdateTenantBranchRequest` (both Admin and Tenant guard variants) must resolve the route `{id}` via `$this->route('id')`, matching the correctly-written sibling `Admin/Tenant/UpdateTenantRequest.php`.
- Acceptance: Updating a branch no longer throws an unhandled exception; uniqueness validation correctly excludes the branch being updated.

### Service Interface Completeness

**REQ-027-005**: `TenantServiceInterface` and `TenantBranchServiceInterface` must declare `import`, `export`, and `validateImport`, matching the methods their Controllers actually call on the bound implementations.
- Acceptance: Both interfaces list every method their respective Controller invokes; no controller call relies on a method absent from its injected interface's type.

### ACL Granularity (optional hardening)

**REQ-027-006**: `TenantBranch` admin endpoints should use their own `tenant-branches.*` permission keys instead of reusing `tenants.*`, so branch management can be granted independently of tenant management.
- Acceptance: `config/acl.php` gains a `tenant-branches` permission group; `Admin/TenantBranchController` middleware references the new keys; existing admins with `tenants.*` grants continue to work if the new keys are seeded alongside (migration/seeder concern, addressed in tasks).

### Test Coverage

**REQ-027-007**: The Tenant module must have a `Modules/Tenant/tests/Feature` suite registered in `phpunit.xml`, covering: Tenant CRUD (admin), tenant self-service profile update, branch CRUD (admin + tenant), public branch browsing scoped-to-tenant (verifying REQ-027-003), and the fixed branch-update FormRequest (verifying REQ-027-004).
- Acceptance: `php artisan test Modules/Tenant` runs and passes.

### Code Consistency

**REQ-027-008**: `Tenant.php`, `TenantBranch.php`, `BranchVendorAccess.php`, `TenantRepository.php`, `TenantService.php`, `Contracts/TenantServiceInterface.php` must declare `strict_types=1`.
- Acceptance: No listed file lacks the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `documentation/modules/tenant.md`/`multitenancy.md`/`workflows/tenant-management.md` describe an undeployed `stancl/tenancy` implementation | Documentation accuracy vs. constitution's actual "manual filtering" design | Critical |
| `dealer-platform/tenants` routes point at nonexistent controller methods (`tenant-api.php:31-32`) | Runtime correctness | Critical |
| Public `user-api` branch endpoints apply no tenant scoping, leaking all tenants' branches | Constitution Principle I | High |
| `UpdateTenantBranchRequest` uses `request('id')` instead of `$this->route('id')` on both guards, throwing on every update | Runtime correctness (`Admin/Tenant/UpdateTenantRequest.php` is the correct sibling pattern) | High |
| `TenantServiceInterface`/`TenantBranchServiceInterface` missing `import`/`export`/`validateImport` | Constitution Principle II (interface contract completeness) | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |
| Branch admin endpoints reuse `tenants.*` ACL keys instead of their own | RBAC granularity convention | Low |
| 6 files missing `declare(strict_types=1)` | CLAUDE.md Conventions | Low |
| Stale "status removed" comments in `Admin/TenantController.php:80-81,101-103` | Documentation/code hygiene, corroborates Critical gap #1 | Informational |

## Success Criteria

- `documentation/modules/tenant.md`, `documentation/multitenancy.md`, and `documentation/workflows/tenant-management.md` accurately describe the guard-based resolution mechanism actually in use.
- No route in the Tenant module points at a nonexistent controller method.
- Public branch browsing never returns more than one tenant's branches in a single response, and cross-tenant branch access returns 404.
- Branch updates succeed without throwing an unhandled exception.
- Both Service interfaces list every method their Controller calls.
- `php artisan test Modules/Tenant` exists and passes.
- No behavior change to any already-working admin Tenant/Branch CRUD, tenant self-service profile flow, working-hours/owners update, or import/export flow.

## Tenant Isolation Rules

- `tenant_id` for `tenant-api`/`vendor-api`/`user-api` guards is resolved via `Auth::guard($guard)->user()->tenant_id` (the `ResolvesTenantContext` trait) — never from the request body. This is already correct for the `tenant-api` surface.
- The public `user-api` branch endpoints currently violate this rule by not scoping at all (REQ-027-003 fixes this) — a requested tenant identifier (route/query param resolved against a real `Tenant`, not a client-supplied trust boundary bypass) must gate every returned branch.
- Cross-tenant branch access must return 404, not 403 or the record itself, per the constitution's anti-enumeration rule.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Tenant (`tenants`) | Platform tenant/business | No (the tenant itself — platform-level) |
| TenantBranch (`tenant_branches`) | Physical/virtual branch owned by a tenant | Yes |
| BranchAddress | 1:1 address for a branch | Yes (via branch) |
| BranchVendorAccess | Vendor-to-branch access grant | Dual (tenant + vendor) |
| TenantSetting | Per-tenant settings | Yes |

## Reference Modules

- `Modules/Admin` (specs/025-admin-audit), `Modules/Notification` (specs/024-notification-audit) — layering reference.
- `Modules/Pricing`, `Modules/Wishlist` — `Requests/{Surface}/<Entity>/` convention reference (Tenant module already follows this correctly, confirmed).
- `Admin/Tenant/UpdateTenantRequest.php` (within this same module) — the correct `$this->route('id')` pattern that `UpdateTenantBranchRequest` should mirror.

## Documentation Sources

- `documentation/modules/tenant.md`, `documentation/modules/branch.md` (contain the stale `stancl/tenancy` description)
- `documentation/multitenancy.md`, `documentation/workflows/tenant-management.md` (same)
- `documentation/business-rules.md`, `documentation/api-reference.md`, `documentation/ai-context.md`
- `.specify/memory/constitution.md` (Principle I, "Tenant Isolation Mandate" — already flags this exact doc/reality gap)

## Edge Cases

- What tenant identifier should gate public branch browsing (REQ-027-003) — a route segment (`/tenants/{tenant}/branches`), a required query param, or a resolved-from-domain default? → Resolved in Clarifications below.
- What happens to existing admins with `tenants.*` permission grants once `tenant-branches.*` keys are introduced (REQ-027-006)? → A seeder/migration step should grant the new keys to any admin/role that currently holds the old `tenants.*` keys, to avoid an access regression; tracked as a task, not a spec-level requirement change.

## Assumptions

- REQ-027-002's choice (implement vs. remove the dealer-platform routes) depends on whether "browse other tenants" is a real, wanted feature — resolved in Clarifications.
- REQ-027-006 (ACL granularity) is optional hardening, not required to close a security hole (both are legitimately admin-tier actions today) — included because it's a clear, low-risk convention fix, but can be deferred without blocking the audit's core outcome.

## Dependencies

- **Requires**: Admin (025), Auth (026) — both audited earlier this tier; Tenant's admin surface depends on Admin's account model, Tenant's login flows depend on Auth.
- **Enables**: TenantAdmin (028), Vendor (030), VendorAdmin (031) — all depend on Tenant's resolution mechanism and documentation being accurate before their own audits reference it.

## Out of Scope

- No introduction of `stancl/tenancy` or any domain/subdomain-based tenant resolution — the existing guard-based mechanism is confirmed adequate and is not being replaced, only documented accurately.
- No new `status` state machine (suspended/active) — `is_active` remains the sole lifecycle control unless a future spec adds this as a real feature.
- No change to Tenant/Branch CRUD business logic beyond the listed bug fixes.

## Clarifications

### Session 2026-07-07

- Q: The `dealer-platform/tenants`/`tenants/{id}` routes (REQ-027-002) point at nonexistent controller methods but are documented in `documentation/modules/tenant.md:375-376` as a real "browse other tenants" capability for Tenant Admins. Should this spec implement the missing methods, or remove the routes as a documentation-only feature that was never built? → A: Remove the routes (and correct the doc) rather than implement new business logic. Rationale: this audit's job is to close the gap between docs/code and the constitution, not to design a new cross-tenant-browsing feature from scratch — implementing `showOtherTenants` would require new authorization rules (which tenants can a given Tenant Admin browse, and why) that aren't specified anywhere and would be scope creep for a compliance audit. If "browse other tenants" is a wanted feature, it should get its own from-scratch spec later.
- Q: REQ-027-003 needs a concrete mechanism for scoping public branch browsing to one tenant — a route segment, a required query parameter, or resolution from the request domain? → A: A required `tenant_id` (or tenant `code`/slug) query parameter, validated to reference a real, active `Tenant` before any branch query runs; missing or invalid values return 422, not an empty/unscoped list. Rationale: there is no subdomain/domain-per-tenant mechanism in this codebase (confirmed in Problem/Current State), so a route-segment-per-domain or auto-resolved-from-host approach isn't available; an explicit, validated identifier is the simplest fix consistent with Convention Over Invention and doesn't require inventing new routing infrastructure.

## Notes

- Two genuine design decisions above (remove vs. implement dealer-platform routes; scoping mechanism for public branch browsing) were resolved using the audit's own scope boundary (fix gaps, don't invent features) and Convention Over Invention. All other requirements are directly determined by comparing code to docs/constitution.
