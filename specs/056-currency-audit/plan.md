# Implementation Plan: Currency Module — Audit

**Branch**: `056-currency-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/056-currency-audit/spec.md`

## Summary

Currency's own CRUD/ACL/guard surface is mature, sound, and already
self-documents its deliberate platform-level (non-tenant-scoped) design —
untouched by this audit. The one confirmed defect is at the boundary with
Cart: `CartService::resolveCurrencyId()` imports and queries
`Modules\Currency\App\Models\Currency` directly instead of using Currency's
own already-existing `CurrencyServiceInterface::findByCode()` contract.
Unlike Tax's audit (054), no new interface is needed — only one small
addition (a no-throw fallback-lookup method) plus redirecting Cart's two
existing query call sites through the service layer.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: None new.

**Storage**: N/A — no migration; this is a pure service-layer redirection.

**Testing**: PHPUnit feature tests: one new test in `Modules/Currency/tests/Feature` for the new fallback method, one regression test in `Modules/Cart/tests/Feature` confirming cart creation resolves the same currency as before in both the found and fallback cases.

**Target Platform**: Existing Laravel API — internal consumption only, no route change.

**Performance Goals**: None targeted; same query cost as today (one or two indexed lookups either way).

**Constraints**: Zero change to which currency ends up selected for a new cart, in both the normal and fallback paths — this is a pure architecture-compliance fix, not a behavior change.

**Scale/Scope**: One new interface method + implementation in Currency, one modified consumer method in Cart, one doc correction.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — N/A; Currency is deliberately global, non-tenant-scoped reference data, already correctly documented and unaffected by this audit.
- **Principle II (Module-First Architecture)** — REQ-056-001/002 directly close a confirmed violation: Cart currently imports `Modules\Currency\App\Models\Currency` cross-module. After this plan, Cart depends only on `CurrencyServiceInterface`.
- **Principle III (Convention Over Invention)** — PASS; no new enum, no new pattern — reuses the existing `CurrencyServiceInterface` extension point.
- **Principle IV (Layered Guards and RBAC)** — PASS; no route/guard/ACL change.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route or route-name changes.
- **Principle VII (Observability and Testability)** — This plan adds a regression test to Cart's suite and a new test to Currency's, covering both the found and not-found-fallback paths explicitly.

No violations requiring Complexity Tracking justification — REQ-056-001/002 (Medium, Principle II) is the sole mandatory fix.

## Project Structure

### Documentation (this feature)

```text
specs/056-currency-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Currency/App/Contracts/
└── CurrencyServiceInterface.php     # MODIFIED — add findDefault(string $fallbackCode): ?Currency (or equivalent no-throw fallback method)

Modules/Currency/App/Services/
└── CurrencyService.php              # MODIFIED — implement the new fallback method

Modules/Currency/tests/Feature/
└── CurrencyResolverTest.php         # NEW — covers the fallback method's found/not-found behavior

Modules/Cart/App/Services/
└── CartService.php                  # MODIFIED — resolveCurrencyId() uses CurrencyServiceInterface, no direct Currency model import

Modules/Cart/tests/Feature/
└── CartCurrencyResolutionTest.php   # NEW (or added to an existing Cart test file) — confirms unchanged currency-selection outcome pre/post fix

documentation/modules/currency.md    # MODIFIED — correct the stale "still planned" Cart reference
```

**Structure Decision**: One new interface method + implementation inside
`Modules/Currency`, one modified consumer method inside `Modules/Cart`, one
doc correction. No new routes, migrations, or ACL changes.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-056-001/002 resolves the sole Principle II gap identified in Compliance Gaps.*
