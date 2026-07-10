# Implementation Plan: Tax Module — Audit

**Branch**: `054-tax-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/054-tax-audit/spec.md`

## Summary

Tax's own CRUD stack (Model/Translation, Service/Repository/Contract, Filter,
Resources, four-guard controllers, ACL configs) is mature and sound — this
audit does not touch it. The two confirmed defects live at the boundary with
`Pricing`: `Pricing\TaxStage` queries `Tax::query()->where('tax_class_id',
...)` against a column that doesn't exist on `taxes` (a live SQL-error bug,
dormant only because `products.tax_class_id` is never populated today), and
`taxes.code`'s `unique()` constraint is global instead of per-tenant. This
plan adds a `TaxResolverInterface` owned by Tax, redirects `TaxStage` through
it (removing the direct cross-module Model query and the nonexistent-column
lookup), and fixes the uniqueness constraint via a migration.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. One new migration: drop the global unique index on `taxes.code` and add `unique(['tenant_id', 'code'])`.

**Testing**: PHPUnit feature tests under `Modules/Tax/tests/Feature` (registered in `phpunit.xml` if not already present) plus a Pricing regression test confirming `TaxStage` no longer references the `Tax` model directly and that a product with a non-null `tax_class_id` no longer throws.

**Target Platform**: Existing Laravel API — Tax's four guards, plus the internal Pricing pipeline that consumes the new contract.

**Performance Goals**: None targeted by this plan; `resolveRate()` is a single indexed lookup, same cost as `TaxStage`'s current inline query.

**Constraints**: Zero behavior change to Tax's own CRUD surface. Zero change to `TaxStage`'s exclusive/inclusive tax-mode math — only the rate-sourcing call site changes. The general-rate resolution path must return byte-identical results to today's behavior for every tenant with no `tax_class_id` products (the common case).

**Scale/Scope**: One migration, one new interface + implementation, one modified consumer file (`TaxStage`), no new routes/controllers.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-054-001 directly closes a per-tenant-uniqueness gap (`taxes.code` currently blocks cross-tenant code reuse, which the constitution's SKU/coupon/slug convention explicitly says must not happen); this plan does not proceed without it.
- **Principle II (Module-First Architecture)** — REQ-054-002/003 directly close a violation: Pricing currently imports and queries `Modules\Tax\App\Models\Tax` directly. After this plan, Pricing depends only on `Modules\Tax\App\Contracts\TaxResolverInterface`, restoring the producer-owns-the-interface rule.
- **Principle III (Convention Over Invention)** — No new enum needed; `TaxResolverInterface` follows the same "producer exposes a narrow consumer-facing contract" convention already used by Shipping's `CarrierInterface` and Payment's dual-interface pattern.
- **Principle IV (Layered Guards and RBAC)** — PASS; no route/guard/ACL change. Tax's existing four-guard ACL setup is untouched.
- **Principle V (Migration Discipline)** — REQ-054-001's migration is additive-safe (index change only, no column drop/data loss) and has a working `down()` restoring the global unique constraint.
- **Principle VI (API Surface Consistency)** — PASS; no route or route-name changes.
- **Principle VII (Observability and Testability)** — This plan adds Tax's first `tests/Feature` coverage (confirmed absent) plus a Pricing-side regression test for the `TaxStage` fix.

No violations requiring Complexity Tracking justification — REQ-054-001 (High, Principle I) and REQ-054-002/003 (High defect + Principle II) are mandatory, non-optional tasks per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/054-tax-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Tax/App/
├── Contracts/
│   └── TaxResolverInterface.php        # NEW — resolveRate(int $tenantId): ?string
├── Services/
│   └── TaxResolverService.php          # NEW — implements TaxResolverInterface; the "most recent active row" lookup TaxStage currently inlines
├── Providers/
│   └── TaxServiceProvider.php          # MODIFIED — bind TaxResolverInterface -> TaxResolverService
└── tests/Feature/                      # NEW — TaxResolverTest

Modules/Tax/database/migrations/
└── 2026_07_10_xxxxxx_fix_taxes_code_unique_per_tenant.php   # NEW — drop global unique(code), add unique(['tenant_id','code'])

Modules/Pricing/App/Services/Stages/
└── TaxStage.php                        # MODIFIED — resolve TaxResolverInterface from container; remove direct Tax model query and tax_class_id lookup path

Modules/Pricing/tests/Feature/
└── TaxStageRegressionTest.php          # NEW — confirms no direct Tax model reference; confirms non-null tax_class_id no longer errors
```

**Structure Decision**: One additive migration (index-only change, safe `down()`),
one new Contract + Service pair inside `Modules/Tax`, one modified cross-module
consumer file inside `Modules/Pricing`. No new routes, controllers, or ACL
changes. Tax's `tests/Feature` directory must be added to `phpunit.xml` if not
already registered (confirm during Setup task).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-054-001 (Principle I) and REQ-054-002/003 (Principle II) resolve the two NON-NEGOTIABLE/High gate concerns identified in Compliance Gaps.*
