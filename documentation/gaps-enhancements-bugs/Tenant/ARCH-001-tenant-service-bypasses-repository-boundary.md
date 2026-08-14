# [ARCH] TenantService bypasses repository and service-interface boundaries

**Module:** Tenant
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Services/TenantService.php:15-22`
- `Modules/Tenant/App/Services/TenantService.php:30-56`

**Related code:**
- `Modules/Tenant/App/Repositories/TenantRepository.php`
- `Modules/Tenant/App/Contracts/TenantServiceInterface.php`
- `Modules/Core/App/Services/WorkingHoursService.php`

**Related documentation:**
- `.specify/memory/constitution.md`
- `documentation/architecture.md`
- `documentation/feature-development-guide.md`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — reported layering compliant and missed these paths

## Description

`TenantService` constructs a `Tenant` model, queries it directly, issues static `TenantAdmin` updates, and injects concrete `WorkingHoursService`. These operations bypass the mandated Service→Repository→Model path and service-interface boundary.

## Evidence

- Constructor assigns `$this->model = new Tenant` rather than relying on `TenantRepository`.
- `updateWorkingHours()` calls `$this->model->findOrFail()`.
- `updateOwners()` queries `TenantAdmin::where()` twice.
- The cross-module working-hours dependency is the concrete service rather than its contract.

## Expected behavior

Tenant reads/writes go through `TenantRepository`; TenantAdmin ownership changes go through the owning module's service contract or an explicit consumer-owned port; cross-module services are injected through contracts.

## Actual behavior

Business operations depend directly on two Eloquent models and a sibling concrete service.

## Why it matters

Repository-level scoping, auditing, error handling, and future invariants can be bypassed. The direct updates contributed to the non-atomic owner workflow and make these operations harder to isolate in tests.

## Root cause

These older bespoke methods were added alongside `BaseService` without being migrated to the module layering used by the rest of the codebase.

## Reproduction / Failure scenario

1. Add an ownership/audit rule to TenantAdmin's repository or service.
2. Call Tenant's `updateOwners` endpoint.
3. Direct static Eloquent updates bypass the new rule, producing behavior inconsistent with TenantAdmin-owned workflows.

## Suggested direction

Add repository methods for Tenant lookup and a contract-owned operation for TenantAdmin owner replacement; inject the existing WorkingHours contract instead of the concrete class.

## Tests required

- Service unit tests verify calls through repository/service contracts.
- Tenant lookup failures and owner updates retain existing API behavior.
- Scoping/audit hooks in the owning abstractions execute for these workflows.

## Dependencies / Related findings

- [DATA-002](DATA-002-owner-replacement-is-not-atomic.md)

## Recommendation

Technical debt — address with the owner-atomicity fix so the invariant is centralized once.

## Acceptance criteria

- TenantService contains no direct Tenant/TenantAdmin Eloquent queries.
- Cross-module working-hours orchestration uses a contract.
- Required bindings are registered and covered by tests.

## Resolution

`TenantService` (`Modules/Tenant/App/Services/TenantService.php`) no longer
constructs or queries the `Tenant` model directly: it now overrides
`getRepository(): TenantRepository` (previously absent — the class silently
relied on `BaseService`'s default CRUD methods throwing
`BadMethodCallException`, a latent bug this fix also closes), and both
`updateWorkingHours()` and `updateOwners()` use `TenantRepository::findOrFail()`.
`updateOwners()` no longer touches `TenantAdmin` at all — it delegates to
the new `TenantAdminServiceInterface::replaceOwners()` contract (see
[DATA-002](DATA-002-owner-replacement-is-not-atomic.md), fixed together since
the same lines caused both findings). `WorkingHoursServiceInterface` was
already injected via its contract, not the concrete class — that part of the
finding did not require a change. Service unit tests asserting calls go
through the repository/contract were not added in this pass — flagged as a
follow-up.

