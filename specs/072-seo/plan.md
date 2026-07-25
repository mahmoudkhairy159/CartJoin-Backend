# Implementation Plan: Seo Module — Implementation

**Branch**: `072-seo` | **Date**: 2026-07-11 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/072-seo/spec.md`

## Summary

Seo's models/migrations already match the doc's schema; this plan adds the
full Contract/Service/Repository stack across Admin/Tenant/public surfaces
(removing the out-of-scope User stub, deferring Vendor per Clarifications),
6 new `tenant_settings` SEO columns, redirect-chain-collapse and
loop-prevention, a nightly sitemap job respecting `noindex`/vendor-
suspension, JSON-LD structured data, and public domain-resolved
sitemap/robots routes.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. Two new migrations: `tenant_settings` gains 6 SEO columns; no changes to Seo's own 2 existing tables.

**Testing**: PHPUnit feature tests under `Modules/Seo/tests/Feature` (registered in `phpunit.xml`), including a redirect-chain-collapse test, a loop-prevention test, and a sitemap-exclusion test.

**Target Platform**: Existing Laravel API — Admin/Tenant/public guards; User/Vendor surfaces confirmed correctly absent.

**Performance Goals**: Sitemap/robots.txt are served from storage (pre-generated), never computed at request time.

**Constraints**: A redirect must never chain more than one hop. A redirect that would create a loop must be rejected at creation time. A sitemap must never include a `noindex` or vendor-suspended entity.

**Scale/Scope**: One new migration (6 tenant_settings columns). Full stack for Seo's own 2 tables — 3 Contracts, multiple Services, 2 Repositories, 2 new backed enums, ACL configs for two guards, 1 middleware, 1 scheduled job.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `seo_redirects`/`seo_meta_overrides` are tenant-scoped via `tenant_id`; public routes resolve tenant from domain, never the request body.
- **Principle II (Module-First Architecture)** — Full stack for Seo's own tables; `GenerateSitemapJob` reads `Product`/`Category`/`Brand`/`Cms`'s tables directly for entity collection (read-only reporting-style query, same narrowly-scoped exception reasoning as Dashboard's 063 R6).
- **Principle III (Convention Over Invention)** — New `SeoRedirectType` (`301`/`302`) and `SeoEntityType` (`product`/`category`/`page`/`brand`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering `seo.redirects.manage`/`seo.meta.manage`/`seo.settings.manage`/`seo.sitemap.regenerate`.
- **Principle V (Migration Discipline)** — The new `tenant_settings` migration is additive with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant}/v1/seo/...` prefixes plus unauthenticated public routes (`sitemap.xml`, `robots.txt`) on `web.php`, mirroring CMS's own precedent.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the redirect-chain-collapse and loop-prevention tests (the highest-value correctness properties in this spec).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/072-seo/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Tenant/database/migrations/
└── 2026_07_11_xxxxxx_add_seo_columns_to_tenant_settings_table.php  # NEW — 6 columns

Modules/Seo/App/
├── Enums/
│   ├── SeoRedirectType.php   # NEW — 301/302
│   └── SeoEntityType.php     # NEW — product/category/page/brand
├── Contracts/
│   ├── SeoServiceInterface.php                  # NEW — createRedirect(), getMeta()
│   ├── SitemapGeneratorServiceInterface.php     # NEW — generateSitemap(), getRobotsContent()
│   └── SeoStructuredDataServiceInterface.php    # NEW — forProductJsonLd(), forCategoryJsonLd(), forBreadcrumbJsonLd()
├── Services/
│   ├── SeoService.php
│   ├── SitemapGeneratorService.php
│   └── SeoStructuredDataService.php
├── Repositories/
│   ├── SeoRedirectRepository.php       # NEW — extends CustomBaseRepository
│   └── SeoMetaOverrideRepository.php
├── Jobs/
│   └── GenerateSitemapJob.php           # NEW — scheduled daily 02:30
├── Http/
│   └── Middleware/HandleSeoRedirectsMiddleware.php  # NEW
├── Http/Controllers/
│   ├── Admin/SeoController.php
│   └── Tenant/{SeoRedirectController,SeoMetaController,SeoSettingsController}.php
├── resources/{Admin,Tenant}/  # NEW — Resource
└── Providers/SeoServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/Seo/App/Http/Controllers/User/SeoController.php  # REMOVED — out-of-scope stub

Modules/Seo/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/Seo/routes/{admin,tenant}-api.php  # MODIFIED — wire real routes
Modules/Seo/routes/user-api.php             # MODIFIED — emptied (no User surface)
Modules/Seo/routes/vendor-api.php            # UNCHANGED — confirmed correctly empty
Modules/Seo/routes/web.php                   # MODIFIED — public sitemap.xml/robots.txt, domain-resolved

Modules/Seo/tests/Feature/  # NEW — RedirectChainCollapseTest, SitemapGenerationTest, StructuredDataTest, PublicRoutesTest
```

**Structure Decision**: One new migration (`tenant_settings` SEO columns).
Full stack added within `Modules/Seo`. `Modules/Seo/tests` must be added to
`phpunit.xml`'s testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
