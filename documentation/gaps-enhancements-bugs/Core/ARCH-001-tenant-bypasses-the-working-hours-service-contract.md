# [ARCH] Tenant bypasses the working-hours service contract

**Module:** Core
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Services/TenantService.php:15-33`
- `Modules/Core/App/Contracts/WorkingHoursServiceInterface.php:9-18`
- `Modules/Core/App/Providers/CoreServiceProvider.php:51-58`

**Related code:**
- `Modules/Core/App/Services/WorkingHoursService.php:9-31`
- `Modules/TenantAdmin/App/Services/TenantAdminService.php:19-40`

**Related documentation:**
- `documentation/modules/core.md:38-40`
- `.specify/memory/constitution.md:41-70`

**Related specs:**
- `specs/022-core-audit/spec.md:42-43` — acceptance requires consumers to resolve the interface

## Description

Core binds `WorkingHoursServiceInterface`, and TenantAdmin consumes it, but the primary Tenant service still imports and constructor-injects the concrete `WorkingHoursService`. This violates the explicit acceptance criterion of historical spec 022 and leaves the new binding only partially adopted.

## Evidence

- `TenantService` imports the concrete class and types its property to it.
- The Core provider has a working interface binding.
- `TenantAdminService` demonstrates the intended interface-based consumer pattern.

## Expected behavior

All cross-module consumers depend on `WorkingHoursServiceInterface`; Core may replace/decorate its implementation without changing them.

## Actual behavior

Tenant is compiled directly against Core's implementation despite the available contract.

## Why it matters

It prevents clean substitution/testing and lets implementation changes ripple into a foundation module, undermining the specific architectural repair spec 022 claimed complete.

## Root cause

The interface/binding was added without updating every existing consumer.

## Reproduction / Failure scenario

1. Bind a decorated/fake `WorkingHoursServiceInterface` in a test or deployment.
2. Resolve `TenantService`.
3. Laravel still constructs the concrete `WorkingHoursService`, bypassing the binding.

## Suggested direction

Type `TenantService` against `WorkingHoursServiceInterface` and add an architecture/container test that enumerates consumers.

## Tests required

- A fake interface binding is honored by Tenant and TenantAdmin services.
- No production consumer imports the concrete Core service.

## Affected modules

- Core and Tenant.

## Dependencies / Related findings

- `DATA-003-working-hours-accept-invalid-slot-intervals.md`

## Recommendation

Finish the already-designed contract migration rather than creating a second abstraction.

## Acceptance criteria

- Tenant injects `WorkingHoursServiceInterface`.
- Repo-wide search finds no external concrete-service injection.
- Container/architecture coverage prevents regression.

## Resolution

Fixed on 2026-08-14. `TenantService` and the additional live consumer
`TenantAdminService` now type against `WorkingHoursServiceInterface`; the only
remaining concrete reference is Core's service-provider binding.
