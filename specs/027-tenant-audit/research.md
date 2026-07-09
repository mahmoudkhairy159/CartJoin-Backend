# Phase 0 Research: Tenant Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: Correct documentation instead of implementing `stancl/tenancy`

- **Rationale**: The constitution itself already documents "no global tenant scope yet... manual filtering" as the current, accepted state (Principle I's own text). The three docs describing `stancl/tenancy` are the anomaly, not the code. Implementing `stancl/tenancy` now would be a massive, out-of-scope architectural change for a compliance audit; correcting the docs to match the constitution and the real code is the right-sized fix.
- **Alternatives considered**: Implement `stancl/tenancy` to match the docs (rejected — far exceeds audit scope, not requested by the constitution, and the constitution's own guidance is to "write new modules so they can adopt a global scope later without a rewrite," implying the manual mechanism is intentional for now).

## Decision: Remove the `dealer-platform/tenants` routes rather than implement the missing methods

- Per Clarifications: removing avoids inventing new authorization rules (which tenants a given Tenant Admin may browse) that aren't specified anywhere. If wanted later, it gets its own from-scratch spec.
- **Alternatives considered**: Stub the methods to return an empty list (rejected — this hides the missing feature behind a fake-working response, worse than a clean 404 for an undefined route).

## Decision: Scope public branch browsing via a required, validated `tenant_id`/`code` query parameter

- Per Clarifications: no domain/subdomain mechanism exists to resolve tenant from the request host; a required, validated identifier is the simplest fix using existing infrastructure (a new FormRequest validation rule, not new routing).
- **Alternatives considered**: Route-segment-per-tenant (`/tenants/{tenant}/branches`) (rejected — larger route-surface change than necessary, and the existing repository method `getByTenantId` already accepts a plain `tenant_id` parameter, so a query param is the more mechanical fit).

## Decision: Fix `UpdateTenantBranchRequest` to use `$this->route('id')`

- **Rationale**: `Admin/Tenant/UpdateTenantRequest.php` in the same module already does this correctly for the parent `Tenant` entity — direct within-module precedent, zero new pattern.
- **Alternatives considered**: None — this is a bug fix with an exact existing-code precedent to copy.

## Decision: Add missing methods to `TenantServiceInterface`/`TenantBranchServiceInterface`

- **Rationale**: `import`/`export`/`validateImport` are already implemented on the concrete Service classes and already called by the Controllers — this is purely a contract-completeness fix (declare what's already there), zero behavior change.
- **Alternatives considered**: None.

## Decision: Separate `tenant-branches.*` ACL keys (optional)

- **Rationale**: `tenant_acl.php`'s `my-tenant-management.*` already demonstrates the project's convention of one permission group per distinct resource on the tenant-api surface — extending the same convention to the admin-api surface for Branch (currently reusing `tenants.*`) is consistent, not novel.
- **Alternatives considered**: Leave as-is (viable — not a security hole, both are admin-tier) — retained as optional/lower-priority per the spec.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Global uniqueness of `tenants.email`/`phone`/`code`** — confirmed correct; `Tenant` is itself the platform-level entity, not a tenant-owned resource, so global uniqueness (not per-tenant) is the right rule.
- **`TenantBranchRepository::getByTenantId`/`findOneByTenantId` already centralize tenant filtering in the Repository** — exactly the pattern the constitution asks for; the gap is only that the public User-guard controller doesn't call these with an enforced filter.
- **Layering, envelope, filters, enums, translatable, migrations** — all confirmed compliant, no further research needed.
