# Implementation Plan: Tenant Module — Compliance Audit

**Branch**: `027-tenant-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/027-tenant-audit/spec.md`

## Summary

Tenant's real tenant-resolution mechanism (guard-based, via `ResolvesTenantContext`) is sound, but three separate documentation files describe a `stancl/tenancy` implementation that was never built. This plan corrects the docs, removes two dead-end routes (per Clarifications), adds tenant scoping to the public branch-browsing endpoints (closing a real cross-tenant leak), fixes a broken FormRequest that throws on every branch update, completes two Service interfaces to match actual usage, optionally separates Branch ACL keys from Tenant's, adds `strict_types`, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency; explicitly NOT adding `stancl/tenancy` (see Out of Scope).

**Storage**: MySQL/MariaDB via existing `tenants`, `tenant_branches`, `branch_addresses`, `branch_vendor_accesses`, `tenant_settings` tables — no schema change.

**Testing**: PHPUnit feature tests under `Modules/Tenant/tests/Feature`, registered in `phpunit.xml`; includes a cross-tenant-scoping assertion for REQ-027-003 and a branch-update regression test for REQ-027-004.

**Target Platform**: Existing Laravel API (admin/tenant/user surfaces).

**Project Type**: Web service module (`Modules/Tenant`).

**Performance Goals**: No performance targets change.

**Constraints**: Zero behavior regression for admin Tenant/Branch CRUD, tenant self-service profile/working-hours/owners flows, and import/export; the public branch-browsing fix must not break any currently-working client that already supplies a tenant identifier.

**Scale/Scope**: Single module, 8 requirements (2 Critical, 2 High, 4 Medium/Low), no new entities, no migrations except an optional ACL-seeder step for REQ-027-006.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — This is the principle REQ-027-003 brings into compliance: public branch endpoints currently apply zero tenant scoping, a direct violation ("tenant_id MUST come from resolved context... cross-tenant request returns 404"). **Without REQ-027-003, this plan would leave a confirmed cross-tenant data leak in place** — treated as mandatory, not optional.
- **Principle II (Module-First Architecture)** — PASS overall (Controller→Service→Repository→Model layering confirmed clean); REQ-027-005 strengthens interface-contract completeness, a soft violation, not a layering bypass.
- **Principle III (Convention Over Invention)** — PASS. REQ-027-002 (remove rather than build a new cross-tenant-browsing feature) and REQ-027-003 (query-param scoping, not a new domain-routing mechanism) both explicitly avoid inventing new architecture, per Clarifications.
- **Principle IV (Layered Guards and RBAC)** — PASS; REQ-027-006 is optional hardening (finer-grained ACL keys), not a fix to a broken gate.
- **Principle V (Migration Discipline)** — N/A for the core fixes; REQ-027-006's optional ACL seeder is additive only, no schema migration.
- **Principle VI (API Surface Consistency)** — REQ-027-002 removes two non-functional routes (dead ends returning 500) — this is a correctness fix to the surface, not a surface-consistency violation being introduced.
- **Principle VII (Observability and Testability)** — REQ-027-007 brings this into compliance; zero existing coverage today.

No violations requiring Complexity Tracking justification — REQ-027-003 and REQ-027-007 resolve the two real gate concerns (Principle I leak, Principle VII absence).

## Project Structure

### Documentation (this feature)

```text
specs/027-tenant-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Tenant/
├── App/
│   ├── Http/
│   │   ├── Controllers/User/TenantBranchController.php          # MODIFIED — require + enforce tenant_id scoping (REQ-027-003)
│   │   ├── Requests/{Admin,Tenant}/TenantBranch/UpdateTenantBranchRequest.php  # MODIFIED — request('id') → $this->route('id') (REQ-027-004)
│   │   └── Requests/User/TenantBranch/IndexTenantBranchRequest.php (or equivalent)  # MODIFIED/NEW — validate required tenant_id query param (REQ-027-003)
│   ├── Contracts/{TenantServiceInterface,TenantBranchServiceInterface}.php  # MODIFIED — add import/export/validateImport (REQ-027-005)
│   ├── Models/{Tenant,TenantBranch,BranchVendorAccess}.php        # MODIFIED — add strict_types (REQ-027-008)
│   ├── Repositories/TenantRepository.php                          # MODIFIED — add strict_types (REQ-027-008)
│   ├── Services/TenantService.php                                 # MODIFIED — add strict_types (REQ-027-008)
│   └── config/acl.php                                              # MODIFIED (optional) — add tenant-branches.* keys (REQ-027-006)
├── routes/tenant-api.php                                           # MODIFIED — remove dealer-platform/tenants routes (REQ-027-002)
└── tests/Feature/                                                  # NEW — TenantControllerTest, TenantBranchControllerTest (incl. public-scoping test)
```

### Documentation (outside this feature's specs/ folder, but part of REQ-027-001)

```text
documentation/modules/tenant.md               # MODIFIED — remove stancl/tenancy description, describe ResolvesTenantContext
documentation/multitenancy.md                 # MODIFIED — same correction
documentation/workflows/tenant-management.md  # MODIFIED — remove suspend/activate workflow reference (no such route exists)
```

**Structure Decision**: No structural change to the module. Route removal (REQ-027-002) and public-endpoint scoping (REQ-027-003) are the only behavior-visible changes; everything else is in-place correctness/consistency fixes plus doc corrections.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-027-003 and REQ-027-007 resolve the two real gate concerns.*
