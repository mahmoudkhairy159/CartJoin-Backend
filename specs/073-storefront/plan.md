# Implementation Plan: Storefront Module — Implementation

**Branch**: `073-storefront` | **Date**: 2026-07-11 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/073-storefront/spec.md`

## Summary

Storefront's doc conflates two responsibilities: a static-pages/menus CRUD
that duplicates CMS's (043) already-real implementation, and a genuinely
distinct composition/BFF layer. This plan builds only the latter — a full
`StorefrontSettingsServiceInterface` and a
`StorefrontCompositionServiceInterface` aggregating already-real Product,
CMS, Banner, Seo, Review, and RecommendationEngine data into cached
home/PDP/PLP responses — leaving `StorefrontPage`/`StorefrontMenu`
unbuilt.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist), Laravel's cache facade — no new dependency.

**Storage**: MySQL/MariaDB for `storefront_settings` only. No changes to `StorefrontPage`/`StorefrontMenu`/`StorefrontMenuItem` (left unbuilt, per Clarifications).

**Testing**: PHPUnit feature tests under `Modules/Storefront/tests/Feature` (registered in `phpunit.xml`), including a tenant-leak test (no `tenant_id` in payloads) and a cache-invalidation test.

**Target Platform**: Existing Laravel API — Admin/Tenant/public/`user-api` guards; Vendor confirmed correctly absent.

**Performance Goals**: Composed responses are cached per `(tenant, locale, currency, page key)`; a single PDP/PLP/home request never issues more round trips than necessary internally (aggregation happens server-side, in one request from the client's perspective).

**Constraints**: A composed response must never include unpublished, out-of-stock (non-backorder), or suspended-vendor content. `tenant_id` must never appear in a response payload. A vendor suspension must invalidate affected cached pages promptly, not wait for natural expiry.

**Scale/Scope**: No new migrations. One new Contract/Service/Repository for `StorefrontSettings`, one new composition Service aggregating 6 already-real modules, one middleware, ACL configs for two guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — Every composed response is scoped to the one resolved tenant; `tenant_id` itself never appears in any payload, per REQ-073-003's explicit acceptance criterion.
- **Principle II (Module-First Architecture)** — `StorefrontCompositionService` consumes each dependency module's own real service/contract (CMS's page/menu service, Product's filter, Review's rating summary, Seo's meta, RecommendationEngine's related-products) — a read-only aggregation layer, not a bypass of any producer's business logic.
- **Principle III (Convention Over Invention)** — No new enum required for this pass (composition responses are structured arrays, not a fixed status machine).
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering `storefront.settings.manage`; public composition endpoints need no ACL.
- **Principle V (Migration Discipline)** — No new migration; `storefront_settings` already exists with the correct schema.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/storefront/...` prefixes plus public composition endpoints.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the tenant-leak and cache-invalidation tests (the two highest-value correctness properties in this spec).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/073-storefront/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Storefront/App/
├── Contracts/
│   ├── StorefrontSettingsServiceInterface.php     # NEW — get(), update()
│   └── StorefrontCompositionServiceInterface.php  # NEW — home(), productDetail(), productListing()
├── Services/
│   ├── StorefrontSettingsService.php
│   └── StorefrontCompositionService.php
├── Repositories/
│   └── StorefrontSettingsRepository.php  # NEW — extends CustomBaseRepository
├── Http/
│   └── Middleware/MaintenanceModeMiddleware.php  # NEW
├── Http/Controllers/
│   ├── Admin/StorefrontController.php
│   ├── Tenant/{StorefrontSettingsController,StorefrontHomeConfigController}.php
│   └── User/StorefrontController.php  # MODIFIED — real composition endpoints, replacing the stub
├── resources/{Admin,Tenant,User}/  # NEW — Resource
└── Providers/StorefrontServiceProvider.php  # MODIFIED — register configs, bind interfaces, register MaintenanceModeMiddleware

Modules/Storefront/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/Storefront/routes/{admin,tenant,user}-api.php  # MODIFIED — wire real routes
Modules/Storefront/routes/vendor-api.php                # UNCHANGED — confirmed correctly empty

Modules/Storefront/tests/Feature/  # NEW — SettingsTest, MaintenanceModeTest, HomeCompositionTest, ProductDetailCompositionTest, ProductListingCompositionTest, CacheInvalidationTest, TenantLeakTest
```

**Structure Decision**: No new migrations. `StorefrontPage`/
`StorefrontMenu`/`StorefrontMenuItem` models/migrations remain in the
codebase but unused (per Clarifications) — no Contracts/Services/
Controllers built against them. `Modules/Storefront/tests` must be added
to `phpunit.xml`'s testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
