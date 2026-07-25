# Implementation Plan: RecommendationEngine Module — Implementation

**Branch**: `070-recommendation-engine` | **Date**: 2026-07-11 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/070-recommendation-engine/spec.md`

## Summary

RecommendationEngine's own doc explicitly defers most of its scope to
Phase 14. This plan builds the three genuinely-real-data-backed
capabilities — related products (content similarity), recently viewed
(Redis), and tenant curation — plus a serve-time re-validation layer that
never trusts a stale precomputed snapshot alone. Frequently-bought-together
and personalized picks are registered but return an explicit unavailable
shape, mirroring this session's established Dashboard/Reports/Webhook
pattern.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, Redis (already used elsewhere in the codebase for caching) — no new dependency.

**Storage**: MySQL/MariaDB for `product_relations`/`recommendation_exclusions`; Redis for the recently-viewed list (not a DB table, per the doc's own design).

**Testing**: PHPUnit feature tests under `Modules/RecommendationEngine/tests/Feature` (registered in `phpunit.xml`), including a serve-time re-validation test (stale precomputed row vs. live status) and a public-access test.

**Target Platform**: Existing Laravel API — public/User/Tenant guards; Admin/Vendor confirmed correctly absent per the doc's own Guards header.

**Performance Goals**: Served recommendations are cached; `RelatedProductsJob` runs nightly, never at request time.

**Constraints**: A served recommendation must never include a product that is currently unpublished, out-of-stock (non-backorder), or vendor-unapproved — regardless of what the precomputed row says. Tenant curation always overrides computed scores. Public endpoints require no authentication.

**Scale/Scope**: One new migration set (`product_relations`, `recommendation_exclusions`), one new Contract/Service/Repository, two new backed enums, one nightly job.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `product_relations`/`recommendation_exclusions` are tenant-scoped via `tenant_id`; Redis keys are namespaced per `(tenant, user)`, matching the doc's own explicit "no cross-tenant signal leakage" rule.
- **Principle II (Module-First Architecture)** — `RecommendationService` queries `Product`'s tables directly for live-status re-validation (read-only, same narrowly-scoped exception reasoning as Dashboard's 063 R6) — this is serve-time filtering, not a request-time consumer bypassing a producer's business logic.
- **Principle III (Convention Over Invention)** — New `ProductRelationType` (`similar`/`frequently_bought`/`curated`) and `RecommendationExclusionScope` (`all`/`similar`/`fbt`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `tenant_acl.php` registering `recommendations.manage`; public endpoints need no ACL (unauthenticated by design).
- **Principle V (Migration Discipline)** — Two new additive migrations, each with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{user,tenant}/v1/...` prefixes (plus unauthenticated public routes on the User route file, guard-gated per-action, not per-file).
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the serve-time re-validation test (the highest-value correctness property in this spec).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/070-recommendation-engine/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/RecommendationEngine/Database/migrations/
├── 2026_07_11_xxxxxx_create_product_relations_table.php          # NEW
└── 2026_07_11_xxxxxy_create_recommendation_exclusions_table.php   # NEW

Modules/RecommendationEngine/App/
├── Enums/
│   ├── ProductRelationType.php              # NEW
│   └── RecommendationExclusionScope.php     # NEW
├── Contracts/
│   └── RecommendationServiceInterface.php   # NEW — forProduct(), recentlyViewed(), frequentlyBoughtTogether(), personalized(), pin(), exclude()
├── Services/
│   └── RecommendationService.php            # NEW
├── Jobs/
│   └── RelatedProductsJob.php                # NEW — nightly, per tenant
├── Repositories/
│   ├── ProductRelationRepository.php         # NEW — extends CustomBaseRepository
│   └── RecommendationExclusionRepository.php # NEW
├── Http/
│   └── Controllers/
│       ├── User/RecommendationEngineController.php   # MODIFIED — real endpoints, public + auth-gated split, replacing the stub
│       └── Tenant/RecommendationController.php        # NEW — curation
├── resources/{User,Tenant}/  # NEW — Resource
└── Providers/RecommendationEngineServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/RecommendationEngine/config/
└── tenant_acl.php     # NEW

Modules/RecommendationEngine/routes/{user,tenant}-api.php  # MODIFIED — wire real routes, public where the doc specifies
Modules/RecommendationEngine/routes/admin-api.php            # UNCHANGED — confirmed correctly empty
Modules/RecommendationEngine/routes/vendor-api.php            # UNCHANGED — confirmed correctly empty

Modules/RecommendationEngine/tests/Feature/  # NEW — RelatedProductsTest, RecentlyViewedTest, CurationTest, ServeTimeRevalidationTest, PublicAccessTest
```

**Structure Decision**: Two new migrations for this module's own two
entities. Full stack added within `Modules/RecommendationEngine`, reading
`Product`'s tables directly for live-status filtering.
`Modules/RecommendationEngine/tests` must be added to `phpunit.xml`'s
testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
