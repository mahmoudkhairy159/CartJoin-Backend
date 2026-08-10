# [ARCH] Wallet bypasses repository and resource contracts

**Module:** Wallet
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletReportingService.php:23-40`
- `Modules/Wallet/App/Services/WalletReconciliationService.php:16-34`
- `Modules/Wallet/App/Services/WalletCheckoutService.php:37-55`

**Related code:**
- `Modules/Wallet/App/Providers/WalletServiceProvider.php:34-57`
- `Modules/Wallet/App/Http/resources/User/Wallet/WalletAccountResource.php`
- `Modules/Wallet/App/Http/Resources/User/Wallet/WalletAccountResource.php`

**Related documentation:**
- `.specify/memory/project.md:78-120`
- `AGENTS.md:168-170`

**Related specs:**
- `specs/061-wallet/plan.md`

## Description

Wallet services inject concrete repositories, repository interfaces do not exist, and reporting/reconciliation also query models and `DB::table` directly. User resources are duplicated by path casing and services manually serialize responses; tenant/admin paths return raw model arrays.

## Evidence

The Contracts directory contains service/integration interfaces only. Service constructors type concrete repository classes. The provider binds service contracts but no repository contracts. Reporting/reconciliation contain direct database/model reads, and duplicate `Resources`/`resources` Wallet classes are not the stable response boundary.

## Expected behavior

The required flow is Controller → ServiceInterface → Service → RepositoryInterface → Model, with API Resources/Collections owning response representation.

## Actual behavior

Financial query/storage and presentation concerns are spread across services, concrete repositories, raw queries, and manual arrays.

## Why it matters

The module is harder to isolate in tests, change safely, enforce tenant predicates consistently, or evolve API contracts without exposing internal fields.

## Root cause

Implementation optimized for rapid feature completion and retained scaffold/casing drift instead of converging on current module boundaries.

## Reproduction / Failure scenario

1. Attempt to substitute a repository for a Wallet service test.
2. The service requires the concrete implementation.
3. Change a model fillable/cast field.
4. Raw `toArray()` responses can change without a Resource contract review.

## Suggested direction

Introduce repository contracts, centralize all authoritative queries/mutations, choose one capitalized Resource tree, and return typed Resources/Collections per surface.

## Tests required

- Container resolves every service and repository interface.
- Services are testable through contract doubles.
- Resources expose an explicit stable field set.
- Tenant predicates remain centralized for every repository query.

## Affected modules

- Shared module conventions and future Reports integrations.

## Dependencies / Related findings

- `TEST-001-wallet-test-suite-omits-most-live-contracts.md`

## Recommendation

Plan this as a behavior-preserving architecture convergence after critical financial fixes.

## Acceptance criteria

- Every repository has an interface and provider binding.
- Services do not directly query/mutate Wallet models or raw tables.
- One canonical Resource/Collection tree owns each API representation.
