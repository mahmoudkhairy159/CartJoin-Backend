# Implementation Plan: RecommendationEngine Module — Implementation

**Branch**: `070-recommendation-engine` | **Date**: 2026-08-06 (rewritten) | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/070-recommendation-engine/spec.md`

## Summary

The prior spec deferred most rails on the (now-false) premise that `Order`
was unimplemented. With `Modules/Order` fully real, this plan builds **all
seven** documented rails — related (content similarity), frequently-bought-
together (order co-occurrence), recently viewed (Redis, guest-aware), tenant
curation (pin/exclude/placement), cold-start bestsellers, content-based
personalized, and trending (sales velocity) — on a single serve-time
re-validation core that never trusts a stale precomputed snapshot. Four
nightly jobs compute the data; one queued job handles telemetry; an optional
`StockResolverInterface` port keeps `Inventory` decoupled. ML/collaborative-
filtering remains deferred (doc P3).

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change).
`declare(strict_types=1)` in all new files.

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`
(via `Modules\BaseModule\App\Repositories\CustomBaseRepository`), Redis (already
used for caching). No new composer dependency.

**Storage**:
- MySQL/MariaDB for `product_relations`, `recommendation_exclusions`,
  `recommendation_rankings`, `recommendation_metrics`.
- Redis for the recently-viewed list (not a DB table — research.md R5).
- Laravel `Cache::remember` for served rails (`Dashboard`/`Settings` pattern).

**Testing**: PHPUnit feature tests under `Modules/RecommendationEngine/tests/Feature`.
`Modules/RecommendationEngine/tests` is **not** currently registered in
`phpunit.xml` and must be added (one `<testsuite>` entry, matching the
per-module pattern). Coverage from day one (Constitution VII), including:
serve-time re-validation against a stale precomputed row (REQ-070-001), public
vs auth access matrix (REQ-070-009), tenant-isolation of personalized
(REQ-070-008), and the queued-telemetry guarantee (REQ-070-010).

**Target Platform**: Existing Laravel API — public/User/Tenant guards;
Admin/Vendor confirmed correctly absent per the doc's own Guards header.

**Performance Goals**: Served rails cached; all computation runs in nightly
queued jobs, never at request time; track endpoints return `202` without
synchronous DB writes.

**Constraints**:
- A served recommendation must never include a product that is currently
  unpublished, out-of-stock (non-backorder), or vendor-unapproved — regardless
  of what the precomputed row says.
- Tenant curation always overrides computed scores (but is itself
  live-filtered).
- Enum columns are `tinyInteger` (never DB-native `enum`); money is `DECIMAL`.
- No cross-tenant signal leakage (recently-viewed, personalized, all jobs).
- Long-running work goes through queued jobs (queues: `default` for jobs,
  `maintenance` acceptable for nightly batch).

**Scale/Scope**: Four new additive migrations, four backed enums, one new
Service (+ interface), three Repositories, one eligibility checker, one
optional port contract, five jobs, two controllers (User rewritten, Tenant
new), Form Requests + Resources, `config/recommendations.php` +
`config/tenant_acl.php`, route-file rewrites.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — All four new tables carry `tenant_id`
  from context; Redis keys are namespaced per `(tenant, user|session)`; FBT,
  trending, bestseller, and personalized queries are all
  `where('tenant_id', $ctx)`; personalized uses the buyer's own tenant orders
  only. Cross-tenant requests for these resources are not possible by
  construction (tenant comes from resolved context, never the body). ✓
- **Principle II (Module-First Architecture)** — The eligibility checker and
  jobs read `Product`/`Order`/`Vendor` tables read-only (same narrowly-scoped
  exception as Dashboard 063 R6: serve-time filtering / batch reads, not a
  request-time consumer bypassing a producer's business logic). Inventory is
  reached only through an optional `StockResolverInterface` port bound with
  `try/catch BindingResolutionException` (Order's optional-contract pattern),
  so this module never reaches into `Modules/Inventory` internals. ✓
- **Principle III (Convention Over Invention)** — Four native backed enums
  (`ProductRelationType`, `RecommendationExclusionScope`,
  `RecommendationPlacement`, `RecommendationRail`) with the standard helper
  set copied verbatim from `OrderStatus`; `tinyInteger` columns;
  Controller→Service(Interface)→Repository→Model layering; `ApiResponseTrait`;
  `BaseFormRequest` (only override `rules()`); eloquentfilter `Filterable` +
  per-entity `ModelFilter`; `JsonResource` Resources. ✓
- **Principle IV (Layered Guards and RBAC)** — New `config/tenant_acl.php`
  (resource `recommendations`, keys `recommendations.show` +
  `recommendations.manage`) merged into `tenant-acl` in
  `registerConfig()` (Banner's exact shape). Public endpoints need no ACL
  (unauthenticated by design). Admin/Vendor absent by design. ✓
- **Principle V (Migration Discipline)** — Four additive migrations, each with
  a working `down()`. Tenant-owned tables use
  `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`. ✓
- **Principle VI (API Surface Consistency)** — Routes follow
  `api/{user,tenant}/v1/...` prefixes; names `<surface>-api.recommendations.<action>`
  (and `<surface>-api.products.<action>` for product-anchored). Public vs auth
  split applied per-action inside `user-api.php`, not per-file. ✓
- **Principle VII (Observability and Testability)** — Feature tests from day
  one, including the serve-time re-validation test (the highest-value
  correctness property), the public-vs-auth matrix, and the queued-telemetry
  non-blocking guarantee. ✓

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/070-recommendation-engine/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/api-contracts.md
├── checklists/requirements.md
└── tasks.md   # /speckit.tasks — produced from this plan
```

### Source Code (repository root)

```text
phpunit.xml   # MODIFIED — add RecommendationEngine testsuite

Modules/RecommendationEngine/Database/migrations/
├── 2026_08_06_xxxxxx_create_product_relations_table.php            # NEW
├── 2026_08_06_xxxxxy_create_recommendation_exclusions_table.php    # NEW
├── 2026_08_06_xxxxxz_create_recommendation_rankings_table.php      # NEW
└── 2026_08_06_xxxx10_create_recommendation_metrics_table.php       # NEW

Modules/RecommendationEngine/App/
├── Enums/
│   ├── ProductRelationType.php            # NEW
│   ├── RecommendationExclusionScope.php   # NEW
│   ├── RecommendationPlacement.php        # NEW
│   └── RecommendationRail.php             # NEW
├── Contracts/
│   ├── RecommendationServiceInterface.php # NEW — extends BaseServiceInterface
│   ├── StockResolverInterface.php         # NEW — optional port
│   ├── ProductRelationRepositoryInterface.php
│   ├── RecommendationExclusionRepositoryInterface.php
│   └── RecommendationRankingRepositoryInterface.php
├── Services/
│   ├── RecommendationService.php          # NEW — implements interface
│   └── RecommendationEligibilityChecker.php # NEW — REQ-070-001 core
├── Repositories/
│   ├── ProductRelationRepository.php          # NEW — extends CustomBaseRepository
│   ├── RecommendationExclusionRepository.php  # NEW
│   └── RecommendationRankingRepository.php    # NEW
├── Models/
│   ├── ProductRelation.php
│   ├── RecommendationExclusion.php
│   ├── RecommendationRanking.php
│   └── RecommendationMetric.php
├── Filters/
│   ├── ProductRelationFilter.php
│   └── RecommendationExclusionFilter.php
├── Jobs/
│   ├── RelatedProductsJob.php                 # NEW — nightly, per tenant
│   ├── FrequentlyBoughtTogetherJob.php        # NEW — nightly, per tenant
│   ├── TrendingJob.php                         # NEW — nightly, per tenant
│   ├── BestsellersJob.php                      # NEW — nightly, per tenant
│   └── RecordRecommendationImpressionJob.php   # NEW — queued beacon
├── Http/
│   ├── Controllers/
│   │   ├── User/RecommendationEngineController.php  # MODIFIED — real endpoints, public + auth split, replacing the stub
│   │   └── Tenant/RecommendationController.php      # NEW — curation + performance
│   ├── Requests/Tenant/Recommendation/
│   │   ├── StoreExclusionRequest.php
│   │   ├── DestroyExclusionRequest.php
│   │   ├── StorePinRequest.php
│   │   └── DestroyPinRequest.php
│   └── Resources/
│       ├── User/Recommendation/RecommendationRailResource.php
│       └── Tenant/Recommendation/{ExclusionResource,PinResource,PerformanceResource}.php
└── Providers/
    └── RecommendationEngineServiceProvider.php  # MODIFIED — registerConfig (merge tenant-acl) + bind interface + optional StockResolver

Modules/RecommendationEngine/config/
├── recommendations.php     # NEW — caps, TTLs, windows, scoring weights
└── tenant_acl.php          # NEW

Modules/RecommendationEngine/routes/
├── user-api.php            # MODIFIED — public rails + auth-gated personalized + track
├── tenant-api.php          # MODIFIED — curation + performance
├── admin-api.php           # UNCHANGED — confirmed correctly empty
└── vendor-api.php          # UNCHANGED — confirmed correctly empty

Modules/RecommendationEngine/tests/Feature/   # NEW
├── RelatedProductsTest.php
├── FrequentlyBoughtTogetherTest.php
├── RecentlyViewedTest.php
├── CurationTest.php
├── TrendingTest.php
├── BestsellerFallbackTest.php
├── PersonalizedTest.php
├── RecommendationEligibilityTest.php
├── PublicAccessTest.php
├── TrackEndpointTest.php
└── TenantCurationControllerTest.php
```

**Structure Decisions**:
- Four new migrations for this module's four entities; no writes to other
  modules' tables (read-only joins only).
- Full stack within `Modules/RecommendationEngine`, mirroring `Banner`
  (controller/ACL/request/resource/service-repo/route) and `Order`
  (Service/Repository/transaction/enum/optional-contract depth). **`Review`
  is not mirrored** — it is a stub.
- `Modules/RecommendationEngine/tests` must be added to `phpunit.xml`'s
  `<testsuites>` block (it is currently absent).
- Optional `StockResolverInterface` keeps `Inventory` decoupled; if `Inventory`
  later provides an implementation, it is bound in this module's provider with
  a `BindingResolutionException` guard.

## Complexity Tracking

*No Constitution Check violations requiring justification.*

## Risk Notes

- **Job runtime on large catalogs**: nightly FBT co-occurrence and content
  similarity are O(products²) in the naive case. Mitigation: per-tenant job
  dispatch, top-N capping, and the `(tenant_id, type, score)` index for fast
  replacement; if a tenant exceeds a configurable size threshold, the job
  processes in category buckets. (Operational tuning, not a spec blocker.)
- **Two-layer vendor gating cost**: the eligibility join touches
  `vendors` + `tenant_vendors`. Mitigation: candidate id sets are small
  (top-N) and the check runs after the cheap publishability filter, so the
  join is bounded.
- **Cache vs. correctness**: caching stores *candidate ids*; REQ-070-001
  re-validation runs on every serve (cache hit or miss), so a stale cache
  never serves an ineligible product — it can only serve a slightly older
  candidate set, which re-validation then prunes.
