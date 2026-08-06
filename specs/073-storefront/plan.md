# Implementation Plan: Storefront Module — Implementation

**Branch**: `073-storefront` | **Date**: 2026-08-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/073-storefront/spec.md`

## Summary

Storefront ships the two responsibilities `documentation/modules/storefront.md`
names: (1) storefront-wide configuration + lifecycle (settings, home
layout, maintenance mode, default-page provisioning), and (2) the public
composition / BFF layer (home / PDP / PLP) aggregating already-real
Product, CMS, Banner, Seo, Review, RecommendationEngine, and Inventory
data into cached, tenant-resolved responses. The dead duplicate page/menu
schema is dropped (CMS, 043, is canonical). Two prerequisites the Brief
depends on are closed: a `TenantVendorStatusChanged` event is added to
`Modules\Vendor` (additive), and `home_config` JSON storage is added to
`storefront_settings`.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change).

**Primary Dependencies**: `nwidart/laravel-modules`,
`prettus/laravel-repository`, `tucker-eric/eloquentfilter`, Laravel's
`Cache` facade. No new composer dependency.

**Storage**: MySQL/MariaDB. One additive column (`storefront_settings.home_config`);
two drop migrations removing the dead `storefront_pages` /
`storefront_page_translations` / `storefront_menus` /
`storefront_menu_items` tables. CMS's tables are untouched (consumed).

**Testing**: PHPUnit feature tests under `Modules/Storefront/Tests/Feature`
(new suite, registered in `phpunit.xml`), plus an additive Vendor feature
test for the new event. Includes: tenant-leak assertion (no `tenant_id`
in any payload), maintenance-mode gating, cache-invalidation-on-suspend,
default-page provisioning, and cross-tenant cache-isolation.

**Target Platform**: Existing Laravel API — Admin/Tenant/public `user-api`
surfaces; `vendor-api` confirmed correctly empty.

**Performance Goals**: Composed responses are cached per
`(tenant, locale, currency, page key)`; each composition aggregates
server-side so the client makes one request per page. A whole-tenant
cache flush (on the rare vendor-suspension event) re-warms lazily.

**Constraints**: A composed response must never include unpublished,
out-of-stock-non-backorder, or suspended-vendor content; `tenant_id`
must never appear in a payload; a vendor suspension must invalidate the
**affected tenant only**; tenant creation must never roll back on a
provisioning failure.

**Scale/Scope**: 2 schema migrations (1 add, 2 drops), 2 new
Contract/Service pairs + 1 repository, 1 new middleware, 1 new
cross-module event + 2 listeners (cache-flush + provision-pages),
controllers/resources/routes for 3 surfaces, ACL configs, en/ar lang.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*
*Re-verified 2026-08-07 against the live `Modules/` tree.*

- **Principle I (Tenant Isolation — NON-NEGOTIABLE)** — `tenant_id`
  always resolved from context (auth claim → host subdomain → validated
  `X-Tenant-ID` header, per the `StorefrontTenantResolver` /
  `Product::resolvedTenantId()` precedent); never from the body. Wrong/
  unresolvable tenant → 404, not 403. The cache-flush listener is
  scoped to the one affected tenant. Default-page provisioning reads
  `tenant_id` from the created-`Tenant` event payload. REQ-073-002/004/
  005/006/007 all carry explicit tenant-isolation acceptance criteria.

- **Principle II (Module-First Architecture — NON-NEGOTIABLE)** —
  Composition consumes each dependency's **service contract** (Banner,
  Review, Seo, RecommendationEngine, Product, Inventory, CMS) — no
  sibling-Eloquent imports. The new `TenantVendorStatusChanged` event
  lives in its owning module (`Vendor`); the listener that reacts to it
  lives in Storefront — Vendor never imports Storefront. Default-page
  provisioning creates rows through `CmsPageService::createOne()` /
  `NavigationMenuService::createOne()`, not by writing CMS's tables
  directly.

- **Principle III (Convention Over Invention)** — Reuses
  `ApiResponseTrait`, Form Requests overriding `failedValidation()`,
  `eloquentfilter`, `CustomBaseRepository`, the per-surface resource
  layout, `StorefrontTenantResolver` (already in CMS). No new pattern
  introduced; one additive enum-free design (composition returns are
  structured arrays, `home_config` is a JSON doc).

- **Principle IV (Layered Guards and RBAC — NON-NEGOTIABLE)** —
  `config/acl.php` (admin) + `config/tenant_acl.php` (tenant) ship
  `storefront.settings.manage` (and `storefront.home.manage` for the
  home-config update). Public composition endpoints need no permission
  (guest-accessible, like CMS's public surface). The Tenant controller
  resolves `tenant_id` lazily per-action (citing the `030`
  constructor-caching bug). No vendor surface → no `vendor_acl.php`
  and `vendor-api.php` stays empty.

- **Principle V (Migration Discipline)** — `home_config` is additive
  (nullable, reversible `down()`). The two drop migrations each carry a
  `down()` that re-creates the original scaffold table verbatim, so a
  rollback restores the prior state exactly. No soft-delete changes.

- **Principle VI (API Surface Consistency)** — Routes follow
  `api/{admin,tenant,user}/v1/storefront/...` prefixes; names are
  `<surface>-api.storefront.<entity>.<action>`. The three route groups
  are registered in `RouteServiceProvider` with the correct prefixes.

- **Principle VII (Observability and Testability)** — Feature tests
  from day one, registered in `phpunit.xml` (newly added). The
  tenant-leak, maintenance-gating, cache-invalidation-on-suspend,
  default-page-provisioning, and cross-tenant-cache-isolation properties
  each get a dedicated test — these are the highest-value correctness
  properties in the spec.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/073-storefront/
├── plan.md            (this file)
├── spec.md            (rewritten)
├── research.md        (rewritten)
├── data-model.md      (rewritten)
├── quickstart.md      (rewritten)
├── contracts/api-contracts.md  (rewritten)
├── checklists/requirements.md  (rewritten)
└── tasks.md           (rewritten)
```

### Source Code (repository root)

```text
Modules/Storefront/App/
├── Contracts/
│   ├── StorefrontSettingsServiceInterface.php        # NEW
│   └── StorefrontCompositionServiceInterface.php     # NEW
├── Services/
│   ├── StorefrontSettingsService.php                 # NEW
│   └── StorefrontCompositionService.php              # NEW
├── Repositories/
│   └── StorefrontSettingsRepository.php              # NEW (extends CustomBaseRepository)
├── Support/
│   └── StorefrontCacheKeys.php                       # NEW (cache key + tenant-prefix helpers)
├── Http/
│   ├── Middleware/
│   │   └── MaintenanceModeMiddleware.php             # NEW
│   └── Controllers/
│       ├── Admin/StorefrontSettingsController.php    # NEW (read-only oversight)
│       ├── Tenant/{StorefrontSettingsController,StorefrontHomeConfigController}.php   # NEW
│       └── User/StorefrontController.php             # REWRITTEN (composition, replaces stub)
├── Http/Requests/Tenant/Storefront/UpdateStorefrontSettingsRequest.php   # NEW
├── resources/
│   ├── Admin/Storefront/StorefrontSettingsResource.php
│   ├── Tenant/Storefront/{StorefrontSettingsResource,StorefrontHomeConfigResource}.php
│   └── User/Storefront/{HomeCompositionResource,ProductDetailCompositionResource,ProductListingCompositionResource,StorefrontSettingsResource}.php   # NEW
├── Listeners/
│   ├── FlushStorefrontCacheOnVendorStatusChange.php  # NEW (reacts to Vendor event)
│   └── ProvisionDefaultPages.php                     # NEW (reacts to eloquent.created: Tenant)
└── Providers/
    ├── StorefrontServiceProvider.php                 # MODIFIED (register configs, bind interfaces, register middleware alias)
    ├── RouteServiceProvider.php                      # MODIFIED (3 route groups; vendor stays empty)
    └── EventServiceProvider.php                      # MODIFIED (register both listeners)

Modules/Storefront/config/
├── config.php          # MODIFIED
├── acl.php             # NEW
└── tenant_acl.php      # NEW

Modules/Storefront/Database/migrations/
├── 2026_08_07_000000_add_home_config_to_storefront_settings_table.php   # NEW (additive)
├── 2026_08_07_000100_drop_storefront_pages_table.php                    # NEW (drop dead)
└── 2026_08_07_000200_drop_storefront_menus_table.php                    # NEW (drop dead)

Modules/Storefront/routes/{admin,tenant,user}-api.php   # MODIFIED (real routes)
Modules/Storefront/routes/vendor-api.php                # UNCHANGED (empty)

# DELETED (dead duplicate schema):
Modules/Storefront/App/Models/{StorefrontPage,StorefrontPageTranslation,StorefrontMenu,StorefrontMenuItem}.php
Modules/Storefront/App/Filters/{StorefrontPageFilter,StorefrontMenuFilter,StorefrontMenuItemFilter}.php
Modules/Storefront/Database/migrations/2026_06_20_301{000,100,200,300}_*.php   # removed; superseded by the drop migrations

Modules/Vendor/                                          # ADDITIVE (event only)
├── App/Events/TenantVendorStatusChanged.php             # NEW
├── App/Services/TenantVendorService.php                 # MODIFIED (dispatch event after commit)
└── Tests/Feature/TenantVendorStatusChangedEventTest.php # NEW (additive test)

Modules/Storefront/Tests/Feature/                        # NEW suite, added to phpunit.xml
├── StorefrontSettingsTest.php
├── MaintenanceModeTest.php
├── HomeCompositionTest.php
├── ProductDetailCompositionTest.php
├── ProductListingCompositionTest.php
├── CacheInvalidationOnVendorSuspendTest.php
├── TenantLeakTest.php
└── ProvisionDefaultPagesTest.php
```

**Structure decisions**:
- No repository interface is added for `StorefrontSettings` (human-
  override precedent from `029`/`030`/`031`/`032`/`035`/`038`:
  concrete repository extends `CustomBaseRepository`).
- `home_config` validation lives in the Form Request, not the model —
  the JSON shape is validated on write and resolved on read.
- The two dead-scaffold create-migrations from `2026_06_20_301*` are
  deleted outright (not "rolled back" by a drop) — they are scaffold
  this rollout owns, and the new drop migrations make
  `migrate`/`migrate:fresh`/`migrate:rollback` all consistent.
