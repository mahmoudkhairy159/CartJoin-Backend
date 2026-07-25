# Tasks: Seo Module — Implementation

**Input**: Design documents from `/specs/072-seo/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Redirect Management, US2 = Sitemap Generation, US3 = Public Domain-Resolved Routes, US4 = Redirect Middleware, US5 = JSON-LD Structured Data.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `072-seo` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Seo/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Seo/App/Enums/{SeoRedirectType,SeoEntityType}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `SeoRedirect`/`SeoMetaOverride` models
- [ ] T005 Create migration adding 6 SEO columns to `tenant_settings`
- [ ] T006 Remove `Modules/Seo/App/Http/Controllers/User/SeoController.php` and empty `Modules/Seo/routes/user-api.php` (no User surface per doc's Route-files declaration); confirm `vendor-api.php` stays empty (deferred per Clarifications)

---

## Phase 2: US1 — Redirect Management with Chain Collapse and Loop Prevention

**Goal**: No redirect chain is ever more than one hop; no loop can ever be created.

- [ ] T007 [US1] Create `Modules/Seo/App/Contracts/SeoServiceInterface.php`
- [ ] T008 [US1] Create `Modules/Seo/App/Repositories/SeoRedirectRepository.php` extending `CustomBaseRepository`
- [ ] T009 [US1] Implement `SeoService::createRedirect()` — resolves the ultimate destination (chain collapse), rejects a would-be loop, enforces `(tenant_id, from_path)` uniqueness
- [ ] T010 [US1] Feature test: creating a redirect to an already-redirected path collapses to the ultimate destination; a would-be loop is rejected, in `Modules/Seo/tests/Feature/RedirectChainCollapseTest.php` (depends on T007-T009)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Sitemap Generation

**Goal**: A generated sitemap never includes a noindex or vendor-suspended entity.

- [ ] T011 [US2] Create `Modules/Seo/App/Repositories/SeoMetaOverrideRepository.php`
- [ ] T012 [US2] Create `Modules/Seo/App/Contracts/SitemapGeneratorServiceInterface.php`
- [ ] T013 [US2] Implement `SitemapGeneratorService::generateSitemap()` — collects active Product/Category/Brand/Cms entities per tenant, excludes `noindex` and vendor-suspended, writes gzipped sitemap index + sub-sitemaps to storage
- [ ] T014 [US2] Implement `SitemapGeneratorService::getRobotsContent()` — custom (`tenant_settings.seo_robots_custom`) or default
- [ ] T015 [US2] Create `Modules/Seo/App/Jobs/GenerateSitemapJob.php` (scheduled daily 02:30)
- [ ] T016 [US2] Feature test: a noindex-flagged entity and a vendor-suspended product are both excluded from the next generated sitemap, in `Modules/Seo/tests/Feature/SitemapGenerationTest.php` (depends on T011-T015)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Public Domain-Resolved Routes

**Goal**: sitemap.xml/robots.txt work unauthenticated, correctly scoped per tenant domain.

- [ ] T017 [US3] Wire `GET /sitemap.xml`, `GET /sitemap-{type}.xml`, `GET /robots.txt` into `Modules/Seo/routes/web.php`, resolving tenant from domain (mirroring CMS's 043 pattern), serving from storage with a 1-hour cache header
- [ ] T018 [US3] Feature test: two different tenant domains each receive their own sitemap/robots content, no authentication required, in `Modules/Seo/tests/Feature/PublicRoutesTest.php` (depends on T013-T017)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Redirect Middleware

**Goal**: A matching path redirects and tracks hits; a non-matching path passes through unaffected.

- [ ] T019 [US4] Create `Modules/Seo/App/Http/Middleware/HandleSeoRedirectsMiddleware.php` — checks `seo_redirects` for the current path + resolved tenant, increments `hit_count` on match, returns the HTTP redirect
- [ ] T020 [US4] Register the middleware on public API routes
- [ ] T021 [US4] Feature test: a configured redirect's `hit_count` increments on each traversal; an unmatched path is unaffected, in `Modules/Seo/tests/Feature/PublicRoutesTest.php` (depends on T019-T020)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — JSON-LD Structured Data

**Goal**: Every entity's SEO block is complete, with sensible defaults.

- [ ] T022 [US5] Create `Modules/Seo/App/Contracts/SeoStructuredDataServiceInterface.php`
- [ ] T023 [US5] Implement `SeoStructuredDataService::forProductJsonLd()`/`forCategoryJsonLd()`/`forBreadcrumbJsonLd()`
- [ ] T024 [US5] Implement `SeoService::getMeta()` — returns an override if one exists, else derives sensible defaults from the entity itself (never a null/missing block)
- [ ] T025 [US5] Feature test: a product with no meta override still returns a complete SEO block with default title/description, in `Modules/Seo/tests/Feature/StructuredDataTest.php` (depends on T022-T024)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T026 Create `Modules/Seo/config/{acl,tenant_acl}.php` registering `seo.redirects.manage`/`seo.meta.manage`/`seo.settings.manage`/`seo.sitemap.regenerate`
- [ ] T027 Register configs + bind all three interfaces in `SeoServiceProvider`
- [ ] T028 Create `Modules/Seo/App/Http/Controllers/{Admin,Tenant}/*Controller.php` and wire `admin-api.php`/`tenant-api.php`
- [ ] T029 Create `Modules/Seo/App/resources/{Admin,Tenant}/*Resource*.php`
- [ ] T030 Feature test: guard + permission matrix across both surfaces, in `Modules/Seo/tests/Feature/SeoControllerTest.php` (depends on T026-T029)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T031 [P] Run `./vendor/bin/pint` against all new `Modules/Seo` and `Modules/Tenant` files
- [ ] T032 Run `specs/072-seo/quickstart.md` scenarios end-to-end
- [ ] T033 Update `documentation/modules/seo.md`'s stale "Scaffolded" status banner; note the deferred Vendor Admin scope resolution
- [ ] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `072-seo` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational.
- **US2 (Phase 3)**: Independent of US1, can run in parallel.
- **US3 (Phase 4)**: Depends on US2 (serves the sitemap it generates).
- **US4 (Phase 5)**: Depends on US1 (uses the redirects it manages).
- **US5 (Phase 6)**: Independent, can run in parallel.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (redirects) → US2 (sitemap generation) — the core.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (public routes) → US4 (middleware) → US5 (structured data) → RBAC/Surfaces — validate with quickstart.md scenario 3; this closes out Seo end to end.
