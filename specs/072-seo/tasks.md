# Tasks: Seo Module — Implementation

**Input**: Design documents from `/specs/072-seo/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Redirect Management, US2 = Sitemap Generation, US3 = Public Host/Header-Resolved Routes, US4 = Redirect Middleware, US5 = JSON-LD Structured Data.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `072-seo` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Seo/Tests` test suite entry to `phpunit.xml` (confirmed currently absent — without this, `php artisan test` will not discover the module's tests)
- [ ] T003 Create `Modules/Seo/App/Enums/SeoEntityType.php` — int-backed enum (PRODUCT=1, CATEGORY=2, PAGE=3, BRAND=4) with the full standard helper set
- [ ] T004 Create `Modules/Seo/App/Enums/SeoRedirectType.php` — int-backed enum (MOVED_PERMANENTLY=301, FOUND=302) with the full helper set (recorded exception, research.md R7)
- [ ] T005 **Rewrite** `Modules/Seo/Database/migrations/2026_06_20_180100_create_seo_meta_overrides_table.php` in place: change `entity_type` from native `enum` to `unsignedTinyInteger` (Principle III fix — module is scaffolded, not shipped). Keep the unique/index/down() intact.
- [ ] T006 Add enum casts to the models: `SeoRedirect.type` → `SeoRedirectType`, `SeoMetaOverride.entity_type` → `SeoEntityType`
- [ ] T007 Create migration `Modules/Tenant/Database/migrations/2026_07_11_xxxxxx_add_seo_columns_to_tenant_settings_table.php` adding the 6 SEO columns (additive, with a working `down()`); append the 6 names to `TenantSetting::$fillable`
- [ ] T008 Create `Modules/Seo/App/Support/SeoTenantResolver.php` — host (`tenants.code` subdomain match) + `X-Tenant-Id` header resolver mirroring Cms's logic, Seo-local (no `Modules\Cms` import)
- [ ] T009 Remove `Modules/Seo/App/Http/Controllers/User/SeoController.php` and empty `Modules/Seo/routes/user-api.php`; confirm `vendor-api.php` stays empty (deferred per Clarifications)

---

## Phase 2: US1 — Redirect Management with Chain Collapse and Loop Prevention

**Goal**: No redirect chain is ever more than one hop; no loop can ever be created.

- [ ] T010 [US1] Create `Modules/Seo/App/Contracts/SeoServiceInterface.php` (redirect + meta methods)
- [ ] T011 [US1] Create `Modules/Seo/App/Repositories/SeoRedirectRepository.php` extending `Modules\BaseModule\App\Repositories\CustomBaseRepository`; add `listForTenant(int $tenantId, array $filters, int $perPage)`, `findForTenant(int $tenantId, int $id): ?SeoRedirect`, `listGlobal(array $filters, int $perPage)`, `findByFromPath(int $tenantId, string $path): ?SeoRedirect`
- [ ] T012 [US1] Implement `SeoService::createRedirect()` — resolves the ultimate destination (chain collapse), rejects a would-be loop, re-collapses any existing redirect pointing at the new `from_path`, enforces `(tenant_id, from_path)` uniqueness inside `DB::transaction`
- [ ] T013 [US1] Implement `SeoService::updateRedirect()` / `deleteRedirect()` / `listRedirects()` / `findRedirect()` (all tenant-scoped; 404 path = null return)
- [ ] T014 [US1] Feature test: creating a redirect to an already-redirected path collapses to the ultimate destination; creating a new redirect re-collapses pointers; a would-be loop is rejected, in `Modules/Seo/Tests/Feature/RedirectChainCollapseTest.php` (depends on T010-T013)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Sitemap Generation

**Goal**: A generated sitemap never includes a noindex entity or a vendor-suspended-on-this-tenant product; keyed on `tenant.code`.

- [ ] T015 [US2] Create `Modules/Seo/App/Repositories/SeoMetaOverrideRepository.php` extending `CustomBaseRepository`; add `findOverride(int $tenantId, SeoEntityType $type, int $entityId): ?SeoMetaOverride`, `noindexEntityIds(int $tenantId, SeoEntityType $type): array`
- [ ] T016 [US2] Create `Modules/Seo/App/Contracts/SitemapGeneratorServiceInterface.php`
- [ ] T017 [US2] Implement `SitemapGeneratorService::generateSitemap(int $tenantId)` — collects published `Product`s (via `scopePublished()`), active `Category`/`Brand`, published `CmsPage`; excludes `noindex` overrides; excludes products whose vendor is `tenant_vendors.status = SUSPENDED` on this tenant (research.md R9 query); writes sitemap index + sub-sitemaps to `storage/app/sitemaps/{tenant.code}/`; returns the index path
- [ ] T018 [US2] Implement `SitemapGeneratorService::getRobotsContent(int $tenantId)` — `tenant_settings.seo_robots_custom` or a sensible default
- [ ] T019 [US2] Create `Modules/Seo/App/Jobs/GenerateSitemapJob.php` (dispatchable with tenantId; idempotent)
- [ ] T020 [US2] Feature test: a noindex-flagged entity and a vendor-suspended-on-this-tenant product are both excluded; the same vendor's product still appears on a tenant where the pivot is APPROVED; file written under `{tenant.code}/`, in `Modules/Seo/Tests/Feature/SitemapGenerationTest.php` (depends on T015-T019)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Public Host-/Header-Resolved Routes

**Goal**: sitemap.xml/robots.txt work unauthenticated, correctly scoped per tenant host/header.

- [ ] T021 [US3] Create `Modules/Seo/App/Http/Controllers/User/SeoPublicController.php` — `sitemapIndex()`, `sitemapType($type)`, `robots()`: resolve tenant via `SeoTenantResolver`, 404 on null, serve from storage with a 1-hour `Cache-Control` header
- [ ] T022 [US3] Wire `GET /sitemap.xml`, `GET /sitemap-{type}.xml` (`type` ∈ products/categories/pages/brands), `GET /robots.txt` into `Modules/Seo/routes/web.php` (no auth; redirect middleware on the group)
- [ ] T023 [US3] Feature test: two different tenant hosts each receive their own sitemap/robots content; `X-Tenant-Id` resolves when the host is ambiguous; unresolved tenant → 404, in `Modules/Seo/Tests/Feature/PublicRoutesTest.php` (depends on T008, T017-T018, T021-T022)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Redirect Middleware

**Goal**: A matching path redirects and tracks hits; a non-matching path passes through unaffected.

- [ ] T024 [US4] Create `Modules/Seo/App/Http/Middleware/HandleSeoRedirectsMiddleware.php` — resolve tenant via `SeoTenantResolver`, look up `seo_redirects` by path + tenant where `is_active = 1`, increment `hit_count` (atomic), return the HTTP redirect with the row's `type` status; pass through on no match/no tenant
- [ ] T025 [US4] Apply the middleware as a route-group middleware on Seo's public `web.php` routes (the codebase convention — no module self-registers global middleware)
- [ ] T026 [US4] Extend `PublicRoutesTest.php` with: a configured redirect's `hit_count` increments on each traversal; an unmatched path is unaffected; an inactive redirect is not honored (depends on T024-T025)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — JSON-LD Structured Data + Meta Defaults

**Goal**: Every entity's SEO block is complete, with sensible defaults.

- [ ] T027 [US5] Create `Modules/Seo/App/Contracts/SeoStructuredDataServiceInterface.php`
- [ ] T028 [US5] Implement `SeoStructuredDataService::forProductJsonLd(Product)` — schema.org Product; `offers.price` = min active variant price (decimal:2 string); `forCategoryJsonLd(Category)`; `forBreadcrumbJsonLd(array)`
- [ ] T029 [US5] Implement `SeoService::getMeta(SeoEntityType, int $entityId, int $tenantId)` — returns an override if one exists, else derives sensible defaults from the entity itself (never a null/missing block); `updateMeta()` upserts per `(tenant_id, entity_type, entity_id)`
- [ ] T030 [US5] Feature test: a product with no meta override still returns a complete SEO block with default title/description; `offers.price` matches the min active variant, in `Modules/Seo/Tests/Feature/StructuredDataTest.php` (depends on T027-T029)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T031 Create `Modules/Seo/config/acl.php` (admin: `seo.redirects.show`, `seo.meta.show`) and `config/tenant_acl.php` (tenant: `seo.redirects.manage`, `seo.meta.manage`, `seo.settings.manage`, `seo.sitemap.regenerate`)
- [ ] T032 Register configs (`mergeConfigFrom` → `acl` / `tenant-acl`) + bind all three interfaces in `SeoServiceProvider::registerServices()`; register `GenerateSitemapJob` schedule daily 02:30 via `$this->app->booted(fn () => app(Schedule::class)->job(GenerateSitemapJob::class)->dailyAt('02:30'))`
- [ ] T033 Create `Modules/Seo/App/Http/Requests/Tenant/{SeoRedirect,SeoMeta,SeoSettings}/{Store,Update}Request.php` extending `BaseFormRequest`
- [ ] T034 Create `Modules/Seo/App/Http/Resources/{Admin,Tenant}/Seo/{SeoRedirectResource,SeoMetaResource,SeoSettingsResource}` + `SeoRedirectCollection`
- [ ] T035 Create `Modules/Seo/App/Http/Controllers/{Admin/SeoController,Tenant/{SeoRedirectController,SeoMetaController,SeoSettingsController,SitemapController}}.php` and wire `admin-api.php` / `tenant-api.php` (controllers extend `Illuminate\Routing\Controller`, use `ApiResponseTrait`, set guard + per-action permission middleware in the constructor)
- [ ] T036 Feature test: guard + permission matrix across admin and tenant surfaces (200 with the right permission, 403 without, 404 cross-tenant), in `Modules/Seo/Tests/Feature/SeoControllerTest.php` (depends on T031-T035)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T037 [P] Run `./vendor/bin/pint` against all new `Modules/Seo` and `Modules/Tenant` files
- [ ] T038 Run `specs/072-seo/quickstart.md` scenarios end-to-end (only on maintainer confirmation; AGENTS.md forbids running the suite unattended)
- [ ] T039 Update `documentation/modules/seo.md`'s stale "Scaffolded" status banner; note the deferred Vendor Admin scope resolution + the Principle III migration correction
- [ ] T040 Update `specs/SPEC-KIT-BACKLOG.md` row for `072-seo` to reflect the revised plan

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies. Foundational for all later phases.
- **US1 (Phase 2)**: Depends on Setup (enums, casts).
- **US2 (Phase 3)**: Depends on Setup (enums, tenant_settings columns). Independent of US1, can run in parallel.
- **US3 (Phase 4)**: Depends on US2 (serves the sitemap it generates) + Setup (SeoTenantResolver).
- **US4 (Phase 5)**: Depends on US1 (uses the redirects it manages) + Setup (SeoTenantResolver).
- **US5 (Phase 6)**: Depends on Setup (enums). Independent, can run in parallel.
- **RBAC/Surfaces (Phase 7)**: Depends on US1, US2, US5 (the services the controllers expose).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (redirects) → US2 (sitemap generation) — the core.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (public routes) → US4 (middleware) → US5 (structured data) → RBAC/Surfaces — validate with quickstart.md scenario 3; this closes out Seo end to end.
