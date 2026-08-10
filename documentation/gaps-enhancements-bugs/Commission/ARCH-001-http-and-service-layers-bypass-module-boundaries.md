# [ARCH] HTTP and service layers bypass module boundaries

**Module:** Commission
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Http/Controllers/Tenant/CommissionController.php:45-63`
- `Modules/Commission/App/Http/Controllers/Admin/CommissionController.php:30-48`

**Related code:**
- `Modules/Commission/App/Services/CommissionRuleService.php:26-38`
- `Modules/Commission/App/Repositories/OrderItemCommissionRepository.php:11-27`

**Related documentation:**
- `AGENTS.md:154-162`
- `documentation/architecture.md:128-146`

## Description

Commission controllers query Eloquent models directly, services inject concrete repositories, and no repository contracts exist. Several endpoints use inline validation and unbounded `per_page` values.

## Evidence

Admin/Tenant/Vendor commission and adjustment reads construct model queries in controllers. `CommissionRuleService` also queries its model directly for lists despite receiving a repository.

## Expected behavior

The project flow is Controller → ServiceInterface → Service → RepositoryInterface → Model, with FormRequests, bounded pagination, and Resources at the HTTP boundary.

## Actual behavior

Authorization/scoping/filter behavior is duplicated across controllers and cannot be verified or reused through one module-owned contract.

## Why it matters

Financial scope fixes must be repeated across surfaces, tests require framework/database coupling, and future consumers can bypass intended invariants.

## Root cause

Implementation optimized for direct delivery while the repository's mandatory boundary conventions were only partially applied.

## Suggested direction

Introduce repository contracts and scoped read/service methods, typed FormRequests/report inputs, and maximum pagination. Keep query services for analytical projections behind service contracts.

## Tests required

- Contract tests for tenant/vendor/admin scopes.
- Pagination caps and validation envelopes.
- Controllers contain no direct model/repository access.

## Affected modules

- BaseModule, Tenant, Vendor, and Reports.

## Dependencies / Related findings

- `GAP-001-admin-reporting-omits-aggregate-and-partial-date-contracts.md`

## Recommendation

Converge boundaries while fixing the financial defects, not as an isolated rewrite.

## Acceptance criteria

- Every HTTP operation delegates through the documented service/repository interfaces.
- Scope and pagination rules have one reusable implementation.
