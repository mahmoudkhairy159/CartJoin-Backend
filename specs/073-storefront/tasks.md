# Tasks: Storefront Module — Implementation

**Input**: Design documents from `/specs/073-storefront/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Storefront Settings, US2 = Maintenance Mode, US3 = Home Page Composition, US4 = Product Detail Composition, US5 = Product Listing Composition, US6 = Cache Strategy with Invalidation.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `073-storefront` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Storefront/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Storefront Settings

**Goal**: One settings row per tenant, safely upserted and updated.

- [ ] T003 [US1] Create `Modules/Storefront/App/Contracts/StorefrontSettingsServiceInterface.php`
- [ ] T004 [US1] Create `Modules/Storefront/App/Repositories/StorefrontSettingsRepository.php` extending `CustomBaseRepository`
- [ ] T005 [US1] Implement `StorefrontSettingsService::get()` (upserts a default row on first access) / `update()`
- [ ] T006 [US1] Feature test: exactly one settings row per tenant; updating one tenant never affects another, in `Modules/Storefront/tests/Feature/SettingsTest.php` (depends on T003-T005)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Maintenance Mode

**Goal**: Maintenance mode hides the storefront from guests while preserving admin access.

- [ ] T007 [US2] Create `Modules/Storefront/App/Http/Middleware/MaintenanceModeMiddleware.php` — 503 with `maintenance_message` (defaulting sensibly if unset) for unauthenticated storefront routes when `maintenance_mode` is on
- [ ] T008 [US2] Register the middleware on public storefront routes only (not Tenant/Admin API)
- [ ] T009 [US2] Feature test: a guest gets 503 during maintenance; the Tenant Admin's own API remains accessible, in `Modules/Storefront/tests/Feature/MaintenanceModeTest.php` (depends on T007-T008)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Home Page Composition

**Goal**: A single home-page request composes banners and featured collections, excluding non-serviceable content.

- [ ] T010 [US3] Create `Modules/Storefront/App/Contracts/StorefrontCompositionServiceInterface.php`
- [ ] T011 [US3] Implement `StorefrontCompositionService::home()` — aggregates active `Banner` placements and featured `Product`/category collections
- [ ] T012 [US3] Feature test: response never includes unpublished/out-of-stock/suspended-vendor content; a tenant with zero active banners returns an empty array, not an error, in `Modules/Storefront/tests/Feature/HomeCompositionTest.php` (depends on T010-T011)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Product Detail Composition

**Goal**: One PDP request returns variants/price/stock/reviews/related-items/SEO, degrading gracefully per section.

- [ ] T013 [US4] Implement `StorefrontCompositionService::productDetail()` — composes `Product` variants/stock (`Inventory`), `Review`'s rating summary, `RecommendationEngine`'s real related-products, `Seo`'s meta/JSON-LD
- [ ] T014 [US4] Feature test: a suspended vendor's product returns not-found, not a partial payload; a product with zero reviews returns an empty rating summary, not a missing key, in `Modules/Storefront/tests/Feature/ProductDetailCompositionTest.php` (depends on T013)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Product Listing Composition

**Goal**: Listing filters behave identically to Product's own filtering.

- [ ] T015 [US5] Implement `StorefrontCompositionService::productListing()` — reuses `Product`'s existing `ProductFilter`/search directly, not a divergent reimplementation
- [ ] T016 [US5] Feature test: listing filter results match calling `Product`'s own filter directly for the same criteria, in `Modules/Storefront/tests/Feature/ProductListingCompositionTest.php` (depends on T015)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Cache Strategy with Invalidation

**Goal**: Cached responses are correctly keyed and promptly invalidated on vendor suspension.

- [ ] T017 [US6] Wrap `home()`/`productDetail()`/`productListing()` in `Cache::remember()` keyed by `(tenant, locale, currency, page-specific key)`
- [ ] T018 [US6] Add a vendor-suspension event listener that invalidates every cached page tagged with the suspended vendor's id
- [ ] T019 [US6] Feature test: a vendor suspended after a page was cached is excluded on the next request, not served stale until natural expiry, in `Modules/Storefront/tests/Feature/CacheInvalidationTest.php` (depends on T011, T013, T017-T018)

**Checkpoint**: US6 complete.

---

## Phase 8: RBAC and Surfaces (cross-cutting)

- [ ] T020 Create `Modules/Storefront/config/{acl,tenant_acl}.php` registering `storefront.settings.manage`
- [ ] T021 Register configs + bind both interfaces in `StorefrontServiceProvider`
- [ ] T022 Create `Modules/Storefront/App/Http/Controllers/{Admin,Tenant}/*Controller.php` and replace `User/StorefrontController`'s stub with real composition endpoints; wire all three route files
- [ ] T023 Create `Modules/Storefront/App/resources/{Admin,Tenant,User}/*Resource*.php`
- [ ] T024 Feature test: no response ever contains `tenant_id`; guard + permission matrix across surfaces, in `Modules/Storefront/tests/Feature/TenantLeakTest.php` (depends on T020-T023)

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T025 [P] Run `./vendor/bin/pint` against all new `Modules/Storefront` files
- [ ] T026 Run `specs/073-storefront/quickstart.md` scenarios end-to-end
- [ ] T027 Update `documentation/modules/storefront.md`: correct the CMS-duplicate-schema claim (note `StorefrontPage`/`StorefrontMenu` are unbuilt, CMS's real implementation is used), fix the stale "Route files" header, update the stale "Scaffolded" status banner
- [ ] T028 Update `specs/SPEC-KIT-BACKLOG.md` row for `073-storefront` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — settings underlie maintenance mode.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Independent of US1/US2, can run in parallel.
- **US4 (Phase 5)**: Independent, can run in parallel.
- **US5 (Phase 6)**: Independent, can run in parallel.
- **US6 (Phase 7)**: Depends on US3/US4 (caches the responses they build).
- **RBAC/Surfaces (Phase 8)**: Depends on US1-US6.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (settings) → US2 (maintenance mode) — the foundational tenant-configuration layer.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (home) → US4 (PDP) → US5 (PLP) — the core composition capability; validate with quickstart.md scenario 2.
4. US6 (caching/invalidation) → RBAC/Surfaces — validate with quickstart.md scenario 3; this closes out Storefront end to end.
