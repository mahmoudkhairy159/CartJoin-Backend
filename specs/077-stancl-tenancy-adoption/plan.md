# Implementation Plan: Platform Tenancy — Adopt stancl/tenancy as the Canonical Single-Database Tenancy Layer

**Branch**: `077-stancl-tenancy-adoption` | **Date**: 2026-08-08 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/077-stancl-tenancy-adoption/spec.md`

## Summary

Replace convention-based, per-query tenant filtering with an enforced platform-wide tenant scope built on `stancl/tenancy` v3.10.1 in single-shared-database mode, across all 11 phases of the root research artifact `stancl-tenancy-package-sage-plan.md`.

The technical approach is **adoption as a standardization layer, not a rewrite**. The package supplies four things: the `Tenant` contract, the `TenantScope` global scope via `BelongsToTenant`, scoped validation rule helpers, and lifecycle events. Everything else — identification, membership, status policy, failure semantics, and background-work context — is application-owned, because the package's own implementations of those are either wrong for this architecture or unsafe against this codebase's existing `ActiveScope`.

Three decisions dominate the design:

1. **A single application-owned `TenantContext`** is the only way context is established, read, or ended. It resolves the tenant model itself (bypassing the guard-conditional `ActiveScope`), applies an explicit surface-aware status policy, and passes a *model instance* to `tenancy()->initialize()` — never a scalar, so the package's `Tenancy::find()` is never reached on any live path.
2. **Two permanent enforcement layers.** `TenantScope` is the primary guarantee; the existing centralized repository-level predicate is retained as defense in depth, because `TenantScope` applies *no filter at all* when tenancy is uninitialized. A single layer fails open.
3. **Octane is in production (RoadRunner).** `Tenancy` is a container singleton holding mutable state across requests on a reused worker. Same-worker cross-request isolation is therefore the rollout's primary production risk and a non-waivable gate.

## Technical Context

**Language/Version**: PHP 8.2+ (`composer.json` platform `^8.2`); `declare(strict_types=1)` mandatory in all new files

**Primary Dependencies**: Laravel 12.58.0 · `nwidart/laravel-modules` 12.0.5 · `stancl/tenancy` 3.10.1 (to be pinned `^3.10`) · `php-open-source-saver/jwt-auth` 2.9.2 (4 guards) · `astrotomic/laravel-translatable` · `tucker-eric/eloquentfilter` · `prettus/l5-repository` · `laravel/octane` ^2.13

**Storage**: Single shared MySQL 8 (`DB_CONNECTION=mysql`). **Never** per-tenant databases or schemas. Tests use SQLite in-memory per `phpunit.xml`.

**Testing**: PHPUnit (Pest is **not** installed). 51 registered testsuites in `phpunit.xml`; module test directories are **not** auto-discovered and must be registered explicitly. Per repository policy, **tests are written but never executed without explicit human authorization**.

**Target Platform**: Linux server. **Laravel Octane with RoadRunner** (`config/octane.php` → `env('OCTANE_SERVER', 'roadrunner')`) serving production — long-lived workers that retain container state between requests.

**Project Type**: Modular monolith web API. Four JWT-guarded surfaces (`api/admin/v1`, `api/tenant/v1`, `api/vendor/v1`, `api/user/v1`) plus a public storefront.

**Performance Goals**: Tenant resolution adds **≤1 database query per request**, memoised for the request lifetime. `TenantScope` adds one `WHERE` predicate per scoped query and must introduce **zero** new N+1 patterns — specifically, the `tenant()` relation must never be lazily loaded during resource serialisation.

**Constraints**: Zero behavior change for correctly-scoped requests at every phase boundary. Forward-only migrations, each with a working `down()`. No destructive data automation. Backfills preview-first, resumable, non-deleting. Existing route contracts and Postman collections unchanged (no `/{tenant}` path prefixes).

**Scale/Scope**: 53 modules · ~200 tables · ~50 queued jobs · 11 rollout phases · 53 requirements · 17 success criteria.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-checked after Phase 1 design.*

| Principle | Gate | Initial | Post-design | Notes |
|---|---|---|---|---|
| **I. Tenant Isolation (NON-NEGOTIABLE)** | Tenant from resolved context never body; cross-tenant → 404; per-tenant uniqueness; global scope adoption | PASS | PASS | This feature **is** the Tenant Isolation Mandate's remedy. The constitution explicitly names `BelongsToTenant` / `stancl/tenancy` single-DB mode as the intended end state. REQ-077-009 forbids body/query tenant selection; REQ-077-016 mandates the uniform 404; REQ-077-022 mandates per-tenant uniqueness. |
| **II. Module-First Architecture** | No business logic in root `app/`; `Controller → ServiceInterface → Service → Repository → Model` | JUSTIFIED | JUSTIFIED | Tenancy infrastructure lands in root `app/` — see Complexity Tracking. Layering is preserved: `TenantContext` is injected into Services/Repositories, never called from Controllers directly. |
| **III. Convention Over Invention** | Reuse established patterns | PASS | PASS | No new response envelope, Form Request, Resource, or Filter convention. The fail-closed trait wraps the package trait rather than inventing scoping. |
| **IV. Layered Guards and RBAC (NON-NEGOTIABLE)** | Guard + permission on every endpoint; vendor dual-scope | PASS | PASS | Context initialization is inserted *after* `auth:{guard}` and membership, *before* `SubstituteBindings` and permission checks (REQ-077-013). Existing `ResolveVendorTenantMiddleware` is called, not replaced. Group E closes the confirmed Category/Tax gaps plus two newly-found ones. |
| **V. Migration Discipline** | Additive, reversible, module-scoped; `down()` required | PASS | PASS | Only backfill + constraint-tightening + index migrations, all module-scoped with `down()`. The generated package migrations are **deleted before any migration command runs**. |
| **VI. API Surface Consistency** | URL prefixes and route naming unchanged | PASS | PASS | Path-based identification explicitly rejected (spec Out of Scope) to preserve `api/{surface}/v1` and the Postman collections. |
| **VII. Observability and Testability** | Feature-testable through guard + permission middleware; long work queued | PASS | PASS | Group A establishes a baseline suite; REQ-077-034 requires queue tests provably fail without the mechanism; REQ-077-039 adds structured tenant/guard/vendor logging. New testsuites registered in `phpunit.xml`. |

**Tenant Isolation Mandate**: satisfied. The mandate states plans that ignore the manual-scoping gap are INVALID and must be sent back to research. This plan closes it via `BelongsToTenant` and additionally retains the manual layer (REQ-077-038), exceeding the mandate's minimum.

**Gate result: PASS** with one justified deviation (Principle II placement), recorded in Complexity Tracking.

## Project Structure

### Documentation (this feature)

```text
specs/077-stancl-tenancy-adoption/
├── plan.md              # This file
├── research.md          # Phase 0 output — decisions + source-verified findings
├── data-model.md        # Phase 1 output — context/status/classification model
├── quickstart.md        # Phase 1 output — per-module adoption runbook
├── contracts/           # Phase 1 output — internal contracts + HTTP behavior
│   ├── tenant-context.md
│   ├── http-tenant-resolution.md
│   ├── job-tenancy.md
│   └── model-scoping.md
├── checklists/
│   └── requirements.md  # Spec quality gate (passing)
└── tasks.md             # Phase 2 — created by /speckit.tasks, NOT by /speckit.plan
```

### Source Code (repository root)

```text
app/
├── Contracts/Tenancy/
│   ├── TenantContextInterface.php          # id/tenant/check/initialize/end/run
│   └── TenantStatusPolicyInterface.php     # surface-aware active/suspended decision
├── Services/Tenancy/
│   ├── TenantContext.php                   # sole implementation; try/finally throughout
│   ├── TenantStatusPolicy.php              # REQ-077-014/015 rules
│   └── SuspendedTenantAllowlist.php        # REQ-077-015a named endpoints, default-deny
├── Http/Middleware/
│   ├── InitializeCurrentTenant.php         # after auth+membership, before bindings
│   └── EndTenancyAfterResponse.php         # terminable; unconditional teardown
├── Models/Concerns/
│   └── BelongsToCurrentTenant.php          # fail-closed wrapper over BelongsToTenant
├── Jobs/Middleware/
│   └── InitializeTenancyForJob.php         # REQ-077-031; replaces QueueTenancyBootstrapper
├── Exceptions/Tenancy/
│   └── TenantNotResolvable.php             # → uniform 404 envelope
├── Providers/
│   └── TenancyServiceProvider.php          # hardened; NO mapRoutes / NO priority inversion
├── Console/Commands/Tenancy/
│   ├── BackfillTenantIdCommand.php         # --dry-run, resumable, non-deleting
│   └── AuditTenantScopingCommand.php       # Phase 0 inventory
└── Scopes/ActiveScope.php                  # UNCHANGED — status, not tenancy

bootstrap/
├── app.php                                 # explicit middleware priority array
└── providers.php                           # + App\Providers\TenancyServiceProvider

config/
├── tenancy.php                             # published + hardened: bootstrappers => []
├── octane.php                              # + flush: [Tenancy::class]
└── queue.php                               # unchanged (no 'central' connection under Option A)

Modules/<Name>/                             # per-module adoption, unchanged layering
├── App/Models/<Entity>.php                 # + BelongsToCurrentTenant (primary models only)
├── App/Repositories/<Entity>Repository.php # centralized predicate RETAINED (REQ-077-038)
├── App/Http/Requests/**/                   # tenant-scoped unique/exists rules
├── App/Jobs/*.php                          # + InitializeTenancyForJob or explicit central
├── App/Providers/RouteServiceProvider.php  # mount workspace middleware (Group E)
└── Database/migrations/                    # backfills, constraints, composite indexes

tests/
├── Support/Tenancy/                        # TenantTestCase, factories, worker harness
└── Feature/Tenancy/                        # cross-cutting isolation matrix

phpunit.xml                                 # + Tenancy testsuite registration
```

**Structure Decision**: The existing modular-monolith layout is preserved exactly. Tenancy is **infrastructure**, so its thin abstraction layer lives in root `app/` under `Contracts/Tenancy`, `Services/Tenancy`, `Http/Middleware`, `Models/Concerns`, and `Jobs/Middleware`. Modules opt in by using `BelongsToCurrentTenant` and mounting middleware; **no module imports `Stancl\*` directly** — the only files referencing the vendor namespace are the ~6 infrastructure files above plus `config/tenancy.php`. This keeps a future package swap or major-version upgrade to a single, bounded change surface.

## Phase 0 — Research

Complete. Output: [research.md](./research.md).

All Technical Context unknowns resolved. Two were carried into design as decisions rather than unknowns:

- **Performance budget** was unspecified in the spec. Resolved: memoise the resolved tenant for the request lifetime; ≤1 additional query per request; assert with a query-count test.
- **Octane server flavour** was unspecified. Resolved: RoadRunner per `config/octane.php`. Worker-reuse semantics are equivalent to Swoole for this purpose — container singletons persist — so `octane.flush` plus terminable teardown applies either way.

The research artifact also records **four corrections to the root research plan** discovered during planning, the most significant being that the vendor middleware gap is wider than the two modules the root plan named.

## Phase 1 — Design & Contracts

Complete. Outputs:

- [data-model.md](./data-model.md) — tenant context state model, surface × status decision matrix, model ownership taxonomy, background-work classification.
- [contracts/tenant-context.md](./contracts/tenant-context.md) — `TenantContextInterface` behavioral contract, including exception-safety obligations the package's own equivalents do not meet.
- [contracts/http-tenant-resolution.md](./contracts/http-tenant-resolution.md) — per-surface resolution, middleware ordering, uniform failure envelope.
- [contracts/job-tenancy.md](./contracts/job-tenancy.md) — unit-of-work context contract, held/quarantined work lifecycle.
- [contracts/model-scoping.md](./contracts/model-scoping.md) — fail-closed trait contract and the two-layer enforcement rule.
- [quickstart.md](./quickstart.md) — per-module adoption runbook and the fixed verification checklist gating each module.

**Post-design Constitution re-check: PASS.** No new violations introduced; the Principle II deviation is unchanged in scope from the initial check.

## Complexity Tracking

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| Tenancy infrastructure in root `app/` rather than a module (Principle II) | Tenant context is required by `bootstrap/app.php`'s middleware priority array, by the root `TenancyServiceProvider`, and by all 53 modules. It is framework-level plumbing, not a business capability, and sits at the same level as the existing `ApiResponseTrait` and `ActiveScope` that the constitution already exempts. | A `Modules/Tenancy/` module was rejected: every other module would then depend on it, inverting the dependency map; `nwidart` module boot order is not guaranteed early enough for middleware-priority registration; and root `bootstrap/app.php` cannot cleanly depend on a module class for its priority array. The constitution's own carve-out for "shared traits, the API response trait, and framework-level helpers" covers this exactly. |
| Two enforcement layers instead of one (REQ-077-038) | `TenantScope` applies **no predicate at all** when tenancy is uninitialized (verified in `TenantScope::apply()`). A single-layer design fails *open* — an initialization bug returns every tenant's rows rather than none. | Removing the manual layer once scopes are proven (the root plan's original Phase 9) was rejected by explicit user decision on 2026-08-08. Drift risk is mitigated by REQ-077-038a: both layers read the same `TenantContext`, asserted by test. |
| One spec covering 11 phases and ~50 modules | Explicit user decision on 2026-08-08, after being offered a narrower foundation-plus-pilot slice. | Mitigated structurally: Groups A–C gate everything downstream, and REQ-077-020 mandates module-by-module adoption with independent reversibility, so incremental delivery is preserved *inside* the single spec. |
