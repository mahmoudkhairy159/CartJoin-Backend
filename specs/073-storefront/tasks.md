# Tasks: Storefront Module — Implementation

> **Implemented 2026-08-07** on branch `073-storefront`. All phases below
> landed; see the per-phase git history and `specs/SPEC-KIT-BACKLOG.md` for
> the implementation summary. Tests are written but NOT executed — the
> repo-wide test env has a pre-existing migration-ordering failure
> (`admin_fcm_tokens` FK → `admins`) that blocks the full suite on master.

**Input**: Design documents from `/specs/073-storefront/`
**Prerequisites**: spec.md, research.md, data-model.md, plan.md,
contracts/api-contracts.md, quickstart.md (all rewritten 2026-08-07).

**Tests**: Included from day one (Constitution Principle VII).

**Organization**: US1 = Settings, US2 = Home config, US3 = Maintenance
mode, US4 = Home composition, US5 = PDP composition, US6 = PLP
composition, US7 = Cache + vendor-suspend invalidation, US8 =
Default-page provisioning.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup & Dead-Schema Removal

- [ ] T001 Confirm branch `073-storefront` and clean tree (`git status`)
- [ ] T002 Add `Modules/Storefront/Tests` testsuite entry to `phpunit.xml` (case-sensitive `Tests` dir per `composer.json` autoload)
- [ ] T003 Delete dead scaffold: `Modules/Storefront/App/Models/{StorefrontPage,StorefrontPageTranslation,StorefrontMenu,StorefrontMenuItem}.php`
- [ ] T004 Delete dead scaffold: `Modules/Storefront/App/Filters/{StorefrontPageFilter,StorefrontMenuFilter,StorefrontMenuItemFilter}.php`
- [ ] T005 Delete the four dead create-migrations `2026_06_20_301{000,100,200,300}_*.php`
- [ ] T006 Create `2026_08_07_000100_drop_storefront_pages_table.php` and `2026_08_07_000200_drop_storefront_menus_table.php` — each `up()` drops the table + dependents, each `down()` re-creates it verbatim from the deleted originals
- [ ] T007 Strip the page/menu references from `Modules/Storefront/Database/Seeders/StorefrontDatabaseSeeder.php` (leave settings-only)

**Checkpoint**: dead schema gone; `php artisan module:migrate-fresh-ordered` runs clean.

---

## Phase 2: US1 — Storefront Settings

- [ ] T008 Create migration `2026_08_07_000000_add_home_config_to_storefront_settings_table.php` (nullable json `home_config`; reversible `down()`)
- [ ] T009 Update `Modules/Storefront/App/Models/StorefrontSettings.php`: add `home_config` to `$fillable` and `$casts` (`'array'`)
- [ ] T010 [US1] Create `App/Contracts/StorefrontSettingsServiceInterface.php` — `get(int $tenantId)`, `update(array $data, int $tenantId)`
- [ ] T011 [US1] Create `App/Repositories/StorefrontSettingsRepository.php` extending `CustomBaseRepository` (model + filter binding)
- [ ] T012 [US1] Implement `App/Services/StorefrontSettingsService.php` — `get()` upserts a default row; `update()` casts `home_config`, strips any body-supplied `tenant_id`, persists
- [ ] T013 [US1] Create `App/Http/Requests/Tenant/Storefront/UpdateStorefrontSettingsRequest.php` with `failedValidation()` override; validates announcement/maintenance/cookie/copyright/social/home_config; `home_config.sections` validated structurally (`array`, each item `type` in allowed set)
- [ ] T014 [US1] Feature test `Tests/Feature/StorefrontSettingsTest.php`: one row per tenant (upsert); update never crosses tenants; `tenant_id` from body is ignored; wrong tenant → 404 (depends T008–T013)

**Checkpoint**: US1 complete.

---

## Phase 3: US3 — Maintenance Mode

- [ ] T015 [US3] Create `App/Support/StorefrontTenantResolver.php` (or import CMS's) — auth claim → host subdomain (`tenants.code`) → validated `X-Tenant-ID` → null; active-tenant check
- [ ] T016 [US3] Create `App/Http/Middleware/MaintenanceModeMiddleware.php` — resolves tenant; if `storefront_settings.maintenance_mode` on and request is to a public storefront route, return 503 with `maintenance_message` (default if unset); skip for `tenant-api`/`admin-api` authenticated requests
- [ ] T017 [US3] Register the middleware alias in `StorefrontServiceProvider` and apply it to the public storefront route group only
- [ ] T018 [US3] Feature test `Tests/Feature/MaintenanceModeTest.php`: guest gets 503 with configured message; default message when unset; Tenant Admin API unaffected; Admin API unaffected (depends T016–T017)

**Checkpoint**: US3 complete.

---

## Phase 4: US2 + US4 + US5 — Composition Service

- [ ] T019 Create `App/Support/StorefrontCacheKeys.php` — `home()`, `product()`, `listing()`, and `tenantPrefix(int)` helpers
- [ ] T020 [US4/US5] Create `App/Contracts/StorefrontCompositionServiceInterface.php` — `home()`, `productDetail()`, `productListing()`, `flushForTenant()`
- [ ] T021 [US2/US4] Implement `StorefrontCompositionService::home()` — read `home_config`; resolve each section via `BannerServiceInterface`, `ProductServiceInterface` (`published=>true`, `tenantId`), `ContentBlockServiceInterface`; cache via `StorefrontCacheKeys::home()`; never serialize `tenant_id`; null/empty config → default composition
- [ ] T022 [US5] Implement `productListing()` — delegate to `ProductServiceInterface::getAll()` forcing `tenantId`+`published`; add `SeoServiceInterface::getMeta(CATEGORY)` when `categoryId` present; cache via `listing()` key (hash of filters)
- [ ] T023 [US5] Implement `productDetail()` — `Product::published()->with([...])` (mirror `User\ProductController::show()`); per-variant stock badge via `InventoryServiceInterface::getBalance()` (fail-open); `ReviewServiceInterface::ratingSummary()`; `RecommendationServiceInterface::forProduct()`; `SeoServiceInterface::getMeta(PRODUCT)` + `SeoStructuredDataServiceInterface::forProductJsonLd()`; `BannerServiceInterface::getActiveBanners('product_page_side')`; cache via `product()` key; suspended-vendor/unpublished → not-found shape
- [ ] T024 Implement `flushForTenant(int $tenantId)` — forget every key matching `tenantPrefix($tenantId)` (array-store-safe via per-tenant key registry)
- [ ] T025 [US4] Feature test `Tests/Feature/HomeCompositionTest.php`: composed payload has banners+sections+blocks; zero-banner tenant returns empty array; suspended-vendor products excluded; `tenant_id` absent everywhere (depends T021)
- [ ] T026 [US5] Feature test `Tests/Feature/ProductListingCompositionTest.php`: filter results match calling Product's own filter for same criteria; only published content; `tenant_id` absent (depends T022)
- [ ] T027 [US5] Feature test `Tests/Feature/ProductDetailCompositionTest.php`: full composed payload; zero-review product → empty summary not missing key; no-balance variant → "unknown" badge; suspended-vendor product → 404 not partial (depends T023)

**Checkpoint**: US2/US4/US5 complete.

---

## Phase 5: US7 — Cache Invalidation on Vendor Suspend

- [ ] T028 Create `Modules/Vendor/App/Events/TenantVendorStatusChanged.php` (constructor: `$tenantVendorId, $tenantId, $vendorId, $status, $previousStatus = null`)
- [ ] T029 Modify `Modules/Vendor/App/Services/TenantVendorService.php::transition()` — capture previous status, dispatch `TenantVendorStatusChanged` after the successful commit (additive; no behavior change)
- [ ] T030 [US7] Create `Modules/Storefront/App/Listeners/FlushStorefrontCacheOnVendorStatusChange.php` — calls `StorefrontCompositionService::flushForTenant($event->tenantId)`
- [ ] T031 Register the listener in `Modules/Storefront/App/Providers/EventServiceProvider.php` against `TenantVendorStatusChanged::class`
- [ ] T032 [US7] Additive Vendor feature test `Modules/Vendor/Tests/Feature/TenantVendorStatusChangedEventTest.php` — event fires on approve/suspend/reject/reset; carries correct `tenantId`/`vendorId`/`status`/`previousStatus`; no dispatch on failed transition
- [ ] T033 [US7] Feature test `Tests/Feature/CacheInvalidationOnVendorSuspendTest.php` — cache a tenant's home/PDP; suspend a vendor in that tenant; next request reflects exclusion; a second tenant's cache is untouched (depends T021/T023/T024/T028–T031)

**Checkpoint**: US7 complete.

---

## Phase 6: US8 — Default-Page Provisioning

- [ ] T034 [US8] Create `Modules/Storefront/App/Listeners/ProvisionDefaultPages.php` — `handle(string|Tenant $event, array $payload=[])`; seed `about/terms/privacy/contact` `CmsPage` drafts + `main-menu` `NavigationMenu` via CMS services; idempotent (skip existing slug/location); swallow + `Log::error` on failure
- [ ] T035 Register the listener against `'eloquent.created: '.Tenant::class` in `Modules/Storefront/App/Providers/EventServiceProvider.php`
- [ ] T036 [US8] Feature test `Tests/Feature/ProvisionDefaultPagesTest.php` — new tenant gets exactly the 4 draft pages + main-menu; idempotent re-run no-ops; provisioning failure logs and does not roll back tenant creation; tenant A's pages never owned by tenant B (depends T034–T035)

**Checkpoint**: US8 complete.

---

## Phase 7: RBAC, Surfaces & Wiring (cross-cutting)

- [ ] T037 Create `Modules/Storefront/config/{acl.php,tenant_acl.php}` — keys: `storefront.settings.show`, `storefront.settings.manage`, `storefront.home.manage`
- [ ] T038 Update `Modules/Storefront/config/config.php` (permissions/middleware refs as needed)
- [ ] T039 Rewrite `Modules/Storefront/App/Providers/StorefrontServiceProvider.php` — `registerConfig()` merging `config.php`/`acl`/`tenant_acl` (module lower-precedence merge, per Settings pattern); bind both interfaces in `registerServices()`; register `MaintenanceModeMiddleware` alias
- [ ] T040 Rewrite `Modules/Storefront/App/Providers/RouteServiceProvider.php` — three route groups (`api/admin`, `api/tenant`, `api/user`) with correct prefixes; vendor group stays empty
- [ ] T041 Create `App/Http/Controllers/Tenant/{StorefrontSettingsController,StorefrontHomeConfigController}.php` — lazy `tenantId()` per action (not constructor); correct `tenantPermission:` middleware per method
- [ ] T042 Create `App/Http/Controllers/Admin/StorefrontSettingsController.php` — read-only; `?tenant_id=` query param (sanctioned admin exception)
- [ ] T043 Rewrite `App/Http/Controllers/User/StorefrontController.php` — `home()`, `products()` (listing), `productDetail($slug)`, `publicSettings()`; tenant via `StorefrontTenantResolver` → 404 on unresolvable; `MaintenanceModeMiddleware` applied at the route group
- [ ] T044 Wire the three route files: `user-api.php` (public, 4 routes), `tenant-api.php` (4 routes), `admin-api.php` (1 route); `vendor-api.php` left empty with a comment
- [ ] T045 Create the Resources: `resources/{Admin,Tenant,User}/Storefront/*Resource.php` (public settings resource omits `maintenance_mode` internals + `tenant_id`)
- [ ] T046 Create `lang/{en,ar}/storefront.php` translation files (maintenance message defaults, error messages, section labels)
- [ ] T047 Feature test `Tests/Feature/TenantLeakTest.php` — assert no `tenant_id` key in any of home/products/PDP/public-settings responses; guard + permission matrix across surfaces; wrong `X-Tenant-ID` → 404 with body parity (anti-enumeration) (depends T037–T045)

**Checkpoint**: all surfaces wired.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T048 Run `./vendor/bin/pint` against all new/modified `Modules/Storefront` and `Modules/Vendor` files
- [ ] T049 Run `php artisan optimize` + `php artisan route:list` to confirm routes load with no fatal
- [ ] T050 Run the quickstart.md scenarios end-to-end (manual smoke)
- [ ] T051 [P] Update `documentation/modules/storefront.md`: status Scaffolded→Implemented; correct the CMS-duplicate-schema claim (note page/menu tables dropped, CMS is canonical); fix stale "Route files" header; note `home_config`, `TenantVendorStatusChanged`, `ProvisionDefaultPages`
- [ ] T052 Update `specs/SPEC-KIT-BACKLOG.md` row for `073-storefront` to reflect the replan + implementation
- [ ] T053 Update `documentation/planning/17-seo-storefront-cms.md` Part B if its schema description now diverges (note the drop + the composition layer)

---

## Dependencies & Execution Order

- **Phase 1 (Setup/Drop)**: no deps — foundational; unblocks everything.
- **Phase 2 (US1 Settings)**: depends on Phase 1 (`home_config` migration).
- **Phase 3 (US3 Maintenance)**: depends on US1 (reads `storefront_settings`).
- **Phase 4 (US2/US4/US5 Composition)**: depends on US1; independent of US3 (can run in parallel after US1).
- **Phase 5 (US7 Cache invalidation)**: depends on US4/US5 (caches the responses they build) + the additive Vendor event (T028–T029).
- **Phase 6 (US8 Provisioning)**: independent of US1–US7; depends only on CMS being real (it is).
- **Phase 7 (Surfaces/Wiring)**: depends on US1–US5 (the services it wires).
- **Phase 8 (Polish)**: depends on everything.

## Implementation Strategy

### MVP First

1. **Phase 1 → Phase 2 (Settings)** — the foundational tenant-config layer.
   **STOP and VALIDATE** with quickstart "Maintenance mode" (settings write + read).
2. **Phase 3 (Maintenance)** — **VALIDATE** the 503 gating + admin/Tenant unaffected.
3. **Phase 4 (Composition home/PDP/PLP)** — the core BFF capability;
   **VALIDATE** with quickstart home + PDP scenarios.
4. **Phase 5 (Cache + Vendor event)** — **VALIDATE** the suspend-invalidates-cache scenario.
5. **Phase 6 (Provisioning)** — **VALIDATE** a new tenant gets its default pages.
6. **Phase 7 (Surfaces/RBAC)** — full guard/permission matrix; **VALIDATE** the tenant-leak test.
7. **Phase 8 (Polish/docs/backlog)** — close out.
