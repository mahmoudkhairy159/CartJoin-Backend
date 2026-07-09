# Implementation Plan: Search Module — Implementation Spec

**Branch**: `037-search` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/037-search/spec.md`

## Summary

`Modules/Search` is 100% scaffold. This plan builds a Phase-1 MVP: a tenant-scoped, guest-accessible Product search endpoint reusing `Product`'s existing `ProductFilter::search()`, filterable by category/brand/price/stock, with basic name-vs-description relevance ordering, plus asynchronous query logging to seed future zero-result analytics. Scout/Meilisearch adoption is explicitly deferred per Clarifications.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (extends `Product`'s existing filter), `astrotomic/laravel-translatable` — no new package (no Scout/Meilisearch per Clarifications).

**Storage**: MySQL/MariaDB. **New migration required**: `search_query_logs` (tenant_id, query text, result count, timestamp).

**Testing**: PHPUnit feature tests under `Modules/Search/tests/Feature`, newly registered in `phpunit.xml`.

**Target Platform**: Existing Laravel API — new `user-api`/`tenant-api`/`admin-api` routes for Search.

**Performance Goals**: Search response time should not regress relative to `Product`'s existing list/filter endpoint, since REQ-037-001 reuses the same underlying filter mechanism; query logging must not add response latency (queued, per REQ-037-004).

**Constraints**: No new external service dependency (Scout/Meilisearch deferred); zero behavior change to `Product`'s existing `ProductFilter::search()` — Search calls it, does not fork it.

**Scale/Scope**: New module build-out, 5 requirements (3 for search itself, 1 logging, 1 admin/tenant visibility), 1 new migration, 1 new queued job.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — Search results and query logs are tenant-scoped from resolved context (guard `tenant_id` or domain/subdomain), never a client-supplied value; cross-tenant log access returns 404.
- **Principle II (Module-First Architecture)** — New `Modules/Search` code follows Controller → ServiceInterface → Service → Repository → Model; Search's Service depends on `Product`'s `ProductServiceInterface`/repository via DI, not by importing `Product`'s Eloquent models directly (mirrors the contract-based fix `036-pricing-audit` REQ-036-002 establishes as the correct pattern).
- **Principle III (Convention Over Invention)** — Reuses `ProductFilter::search()` rather than inventing a new search mechanism; response envelope, FormRequest, Resource, and Filter conventions all followed.
- **Principle IV (Layered Guards and RBAC)** — Guest access on `user-api` (public, no ACL key needed, mirrors `035-product-audit`'s storefront fix); `tenant_acl.php`/`acl.php` ship for the query-log visibility endpoints.
- **Principle V (Migration Discipline)** — `search_query_logs` migration declares `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`, has a working `down()`.
- **Principle VI (API Surface Consistency)** — New routes follow `api/user/v1/search/...`, `api/tenant/v1/search/...`, `api/admin/v1/search/...` prefix/naming conventions.
- **Principle VII (Observability and Testability)** — Query logging goes through a queued job (REQ-037-004), not synchronous; new module ships with `phpunit.xml`-registered tests from day one.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/037-search/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Search/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_create_search_query_logs_table.php  # NEW
├── App/
│   ├── Contracts/SearchServiceInterface.php  # NEW
│   ├── Services/SearchService.php  # NEW — depends on Modules\Product\App\Contracts\ProductServiceInterface via DI
│   ├── Http/
│   │   ├── Controllers/{User,Tenant,Admin}/SearchController.php  # REPLACES stub
│   │   ├── Resources/{User,Tenant,Admin}/Search/*.php
│   │   └── Requests/{Tenant,Admin}/Search/*.php  # query-log filters
│   ├── Models/SearchQueryLog.php  # NEW
│   ├── Repositories/SearchQueryLogRepository.php  # NEW
│   ├── Jobs/LogSearchQueryJob.php  # NEW — queued, REQ-037-004
│   └── Providers/{SearchServiceProvider,RouteServiceProvider}.php  # MODIFIED — bind interfaces, register 3 route groups
├── routes/{user-api,tenant-api,admin-api}.php  # REPLACES stubs
├── config/{acl,tenant_acl}.php  # NEW
└── tests/Feature/  # NEW — SearchControllerTest, SearchFilterTest, SearchQueryLogTest
```

**Structure Decision**: Standard module layering from scratch, matching every other module in this rollout. Search's Service depends on Product's `ProductServiceInterface` (DI-bound contract), not Product's Eloquent models — consistent with the layering-compliance lesson from `036-pricing-audit`.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
