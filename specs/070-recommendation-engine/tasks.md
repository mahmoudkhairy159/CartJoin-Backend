# Tasks: RecommendationEngine Module — Implementation

**Input**: Design documents from `/specs/070-recommendation-engine/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one. The test suite `Modules/RecommendationEngine/tests` must be added to `phpunit.xml` (Phase 1).

**Organization** — 8 phases mapping to the user stories:
- Phase 2 = US1 Related Products
- Phase 3 = US4 Frequently Bought Together
- Phase 4 = US2 Recently Viewed
- Phase 5 = US3 Tenant Curation
- Phase 6 = US6 Cold-start Bestsellers
- Phase 7 = US5 Trending
- Phase 8 = US7 Personalized
- Phase 9 = US Cross-cutting (Public Access, Telemetry, Performance) + RBAC wiring

Every serving/job task depends on T008 (the eligibility checker), because
REQ-070-001 is the central correctness rule.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `070-recommendation-engine` and working tree is clean (`git status`)
- [ ] T002 Add the `<testsuite name="RecommendationEngine"><directory>Modules/RecommendationEngine/tests</directory></testsuite>` entry to `phpunit.xml`
- [ ] T003 Create `Modules/RecommendationEngine/App/Enums/{ProductRelationType,RecommendationExclusionScope,RecommendationPlacement,RecommendationRail}.php` — four backed `int` enums, each with the standard helper set copied verbatim from `Modules/Order/App/Enums/OrderStatus.php`
- [ ] T004 Create `Modules/RecommendationEngine/config/recommendations.php` — defaults: `recently_viewed.cap=50`, `recently_viewed.ttl=30d`, per-rail `cache.ttls`, scoring weights, trending/bestseller windows
- [ ] T005 Create the four migrations: `product_relations`, `recommendation_exclusions`, `recommendation_rankings`, `recommendation_metrics` (per data-model.md; tinyInteger enum columns, FKs on `tenant_id`, working `down()` each)
- [ ] T006 Create the four Models (`ProductRelation`, `RecommendationExclusion`, `RecommendationRanking`, `RecommendationMetric`) — table names, enum casts, `Filterable` on relation/exclusion models, relations, `declare(strict_types=1)`

**Checkpoint**: schema + enums + config in place.

---

## Phase 2: US1 — Related Products

**Goal**: Served related-product recommendations always reflect live product status (REQ-070-001 / REQ-070-002).

- [ ] T007 [US1] Create `Modules/RecommendationEngine/App/Contracts/{ProductRelationRepositoryInterface,RecommendationExclusionRepositoryInterface,RecommendationRankingRepositoryInterface}.php` and the `App/Repositories/*.php` implementations extending `Modules\BaseModule\App\Repositories\CustomBaseRepository` (`model()` + `fileFields(): []`)
- [ ] T008 [US1/Cross] Create `Modules/RecommendationEngine/App/Services/RecommendationEligibilityChecker.php` — given a candidate id set + tenant + scope, return the live-eligible subset by composing `Product::published` + two-layer vendor gating (`vendors.is_active=1` AND `tenant_vendors.status=2`) + exclusions + optional `StockResolverInterface` stock/backorder check (research.md R6/R7)
- [ ] T009 [US1] Create `Modules/RecommendationEngine/App/Contracts/RecommendationServiceInterface.php` (extends `BaseServiceInterface`) with all methods listed in data-model.md
- [ ] T010 [US1] Implement `RecommendationService::forProduct()` — read `type=similar` rows + curated pins for placement, merge (pins first at their `sort_order`), run `RecommendationEligibilityChecker`, dedupe, `Cache::remember`, return `Collection`
- [ ] T011 [US1] Create `App/Jobs/RelatedProductsJob.php` (nightly, per tenant, queued) — compute content similarity (shared categories via `product_category` with `is_primary` weighting + shared `attribute_values` via `product_variant_attributes`), replace `type=similar` rows for the tenant within a DB transaction
- [ ] T012 [US1] Feature test `RelatedProductsTest.php`: (a) same-primary-category product scores higher; (b) a product in-stock at job time but sold out after never appears in a served response (REQ-070-001 acceptance); (c) an excluded product is filtered; (d) an unpublished pinned product is never served (depends on T005-T011)

**Checkpoint**: US1 complete — STOP and VALIDATE quickstart.md scenario 1.

---

## Phase 3: US4 — Frequently Bought Together

**Goal**: Real co-occurrence rail from paid/confirmed orders (REQ-070-003).

- [ ] T013 [US4] Create `App/Jobs/FrequentlyBoughtTogetherJob.php` (nightly, per tenant) — join `order_items` to `orders` where `status ∈ {confirmed,processing,shipped,delivered}` AND `payment_status='paid'`, scoped `tenant_id`; compute product co-occurrence; replace `type=frequently_bought` rows
- [ ] T014 [US4] Implement `RecommendationService::frequentlyBoughtTogether()` — read `type=frequently_bought` rows, eligibility-check, cache, return `Collection`
- [ ] T015 [US4] Feature test `FrequentlyBoughtTogetherTest.php`: (a) given fixture orders, the rail returns real co-occurring products; (b) an out-of-stock co-occurring product is filtered at serve time; (c) an `scope=fbt` exclusion is respected; (d) nullable/deleted `product_id` rows are skipped (depends on T013-T014)

**Checkpoint**: US4 complete.

---

## Phase 4: US2 — Recently Viewed (Redis, guest-aware)

**Goal**: A capped, deduped, TTL'd Redis list per (tenant, user/session) (REQ-070-004).

- [ ] T016 [US2] Implement `RecommendationService::recordView()` — push to `tenant:{id}:user:{id}:recently_viewed` (auth) or `tenant:{id}:guest:{session}:recently_viewed` (guest, `X-Session-Id`), LPUSH after LREM (dedupe), cap via LTRIM, refresh 30-day TTL
- [ ] T017 [US2] Implement `RecommendationService::recentlyViewed()` — read the list (resolve auth vs guest in controller), run eligibility check, return `Collection`
- [ ] T018 [US2] Feature test `RecentlyViewedTest.php`: (a) repeated views don't duplicate; (b) list respects configured cap; (c) TTL is refreshed on push; (d) a guest with `X-Session-Id` gets a working tenant-scoped list; (e) no key is shared across tenants (depends on T016-T017)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Tenant Curation

**Goal**: A tenant's pin/exclude choices always override computed scores (REQ-070-005).

- [ ] T019 [US3] Implement `RecommendationService::pin()` / `unpin()` (writes/removes `type=curated` `product_relations`, optional `placement`+`sort_order`) and `exclude()` / `removeExclusion()` / `listExclusions()` (writes/removes/lists `recommendation_exclusions`); `Cache::forget` on every mutation
- [ ] T020 [US3] Wire curation into `forProduct()` (pins merged ahead of computed candidates per placement + sort_order) and into the eligibility checker (exclusions per scope, `all` applies to every scope)
- [ ] T021 [US3] Feature test `CurationTest.php`: (a) excluding from `similar` removes from related but not `trending` unless also excluded there; (b) a pinned product appears ahead of higher-scored candidates; (c) a later-unpublished pin disappears; (d) `scope=all` removes the product from every rail (depends on T019-T020)

**Checkpoint**: US3 complete — VALIDATE quickstart.md scenario 3.

---

## Phase 6: US6 — Cold-start Bestsellers

**Goal**: Per-category bestseller fallback when no stronger signal exists (REQ-070-007).

- [ ] T022 [US6] Create `App/Jobs/BestsellersJob.php` (nightly, per tenant) — per-category sales-volume top-N from `order_items` scoped `tenant_id`; replace `recommendation_rankings` rows for `(tenant, rail=bestseller, scope_key=category_id)`
- [ ] T023 [US6] Implement `RecommendationService::bestsellersForCategory()` — read ranking, eligibility-check, return `Collection`
- [ ] T024 [US6] Feature test `BestsellerFallbackTest.php`: (a) a category with fixture sales returns its top sellers; (b) cold-start personalized fallback (no user orders) returns bestsellers in recently-viewed categories, else trending (depends on T022-T023)

**Checkpoint**: US6 complete.

---

## Phase 7: US5 — Trending

**Goal**: Sales-velocity rail from real order data (REQ-070-006).

- [ ] T025 [US5] Create `App/Jobs/TrendingJob.php` (nightly, per tenant) — sales-velocity over rolling window from `order_items` scoped `tenant_id` (recent sales weighted higher); replace `recommendation_rankings` rows for `(tenant, rail=trending, scope_key=null)`
- [ ] T026 [US5] Implement `RecommendationService::trending()` — read ranking, eligibility-check, cache, return `Collection`
- [ ] T027 [US5] Feature test `TrendingTest.php`: (a) a recent-sales burst ranks above the same total volume spread over the window; (b) a `scope=trending` exclusion is respected; (c) out-of-stock items filtered at serve time (depends on T025-T026)

**Checkpoint**: US5 complete.

---

## Phase 8: US7 — Personalized (content-based, single-tenant)

**Goal**: Picks from the buyer's own tenant order history; no cross-tenant leakage (REQ-070-008).

- [ ] T028 [US7] Implement `RecommendationService::personalized()` — build a taste profile from the user's own `order_items`→`products`→categories/brands within the resolved tenant; recommend publishable not-yet-purchased products scored by tenant popularity; eligibility-check; cache (short TTL); cold-start → bestsellers in recently-viewed categories → trending
- [ ] T029 [US7] Feature test `PersonalizedTest.php`: (a) a user with orders only in category X receives products predominantly in X; (b) a user with orders only in tenant A never receives a tenant-B product (cross-tenant isolation); (c) `scope=personalized` exclusion respected; (d) cold-start fallback path (depends on T028)

**Checkpoint**: US7 complete — VALIDATE quickstart.md scenarios 4–6.

---

## Phase 9: Cross-cutting — Public Access, Telemetry, RBAC, Surfaces

- [ ] T030 [Cross] Rewrite `Modules/RecommendationEngine/App/Http/Controllers/User/RecommendationEngineController.php` — replace the view-returning stub with real endpoint methods (related, fbt, trending, recently-viewed, personalized, track-view, track); resolve tenant from context and user/session from auth/`X-Session-Id`; return `ApiResponseTrait` envelopes
- [ ] T031 [Cross] Implement `recordImpression()` + the queued `App/Jobs/RecordRecommendationImpressionJob.php` — upsert `recommendation_metrics` `(tenant, rail, product_id, day)`; serve path only dispatches the job (REQ-070-010)
- [ ] T032 [Cross] Create `Modules/RecommendationEngine/App/Http/Controllers/Tenant/RecommendationController.php` (curation + performance) and `App/Http/Requests/Tenant/Recommendation/{StoreExclusion,DestroyExclusion,StorePin,DestroyPin}Request.php` (extend `BaseFormRequest`; `tenant_id` omitted from rules — stamped from guard)
- [ ] T033 [Cross] Create `App/Http/Resources/{User/Tenant}/Recommendation/*Resource.php` (`RecommendationRailResource`, `ExclusionResource`, `PinResource`, `PerformanceResource`)
- [ ] T034 [Cross] Rewrite `routes/user-api.php` — split public rails (related, fbt, trending, recently-viewed, track-view, track) out of the `auth:user-api` group; keep only `personalized` inside it. Rewrite `routes/tenant-api.php` — curation + performance behind `auth:tenant-api` + `tenantPermission:` middleware
- [ ] T035 [Cross] Create `Modules/RecommendationEngine/config/tenant_acl.php` (resource `recommendations`, keys `recommendations.show` + `recommendations.manage`, Banner shape) and wire `registerConfig()` merge into `tenant-acl` in `RecommendationEngineServiceProvider`; bind `RecommendationServiceInterface → RecommendationService`; optionally bind `StockResolverInterface` inside `try/catch BindingResolutionException`
- [ ] T036 [Cross] Feature test `PublicAccessTest.php`: unauthenticated related/fbt/trending/recently-viewed/track → 2xx; unauthenticated personalized → 401
- [ ] T037 [Cross] Feature test `TrackEndpointTest.php`: track-view and track return `202` without sync DB writes; `recommendation_metrics` populated only after the (sync) queue worker runs
- [ ] T038 [Cross] Feature test `TenantCurationControllerTest.php`: guard + permission matrix — tenant admin with `recommendations.manage` can pin/exclude; without it → 403; cross-tenant ids → 404/empty; performance view scoped to own tenant (REQ-070-011)
- [ ] T039 [Cross] Feature test `RecommendationEligibilityTest.php`: an unpublished product, a suspended-vendor product, and a zero-stock-non-backorder product are all filtered even when a precomputed row exists (consolidates REQ-070-001 across rails)

---

## Phase 10: Polish & Cross-Cutting Concerns

- [ ] T040 [P] Run `./vendor/bin/pint` against all new `Modules/RecommendationEngine` files
- [ ] T041 Run `specs/070-recommendation-engine/quickstart.md` scenarios end-to-end
- [ ] T042 Update `documentation/modules/recommendation-engine.md`'s status banner from "Scaffolded" to reflect implemented rails; keep the "Deferred — P3" note accurate for ML/CF only
- [ ] T043 Update `specs/SPEC-KIT-BACKLOG.md` row for `070-recommendation-engine` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies. Foundational for everything.
- **US1 (Phase 2)**: Depends on Phase 1. The eligibility checker (T008) is the shared correctness core — every later serving job depends on it.
- **US4 (Phase 3)**: Depends on T008 (eligibility) + `Order` schema; otherwise independent of US1's serving.
- **US2 (Phase 4)**: Depends on T008; independent of US1/US4 compute.
- **US3 (Phase 5)**: Depends on US1's serving path (curation feeds `forProduct()`).
- **US6 (Phase 6)**: Depends on T008 + `Order` schema; independent.
- **US5 (Phase 7)**: Depends on T008 + `Order` schema; independent.
- **US7 (Phase 8)**: Depends on US6 (cold-start fallback) + T008 + `Order` schema.
- **Cross-cutting (Phase 9)**: Depends on US1–US7 (the surfaces it exposes).
- **Polish (Phase 10)**: Depends on all stories complete.

Parallelizable: Phases 3, 4, 6, 7 can proceed in parallel once Phase 2 (esp. T008) lands.

## Implementation Strategy

### MVP First

1. Phase 1 (Setup) → Phase 2 (US1 Related + eligibility core).
2. **STOP and VALIDATE** with quickstart.md scenario 1 (serve-time stale test — the anchor correctness property).
3. Phase 3 (US4 FBT) + Phase 4 (US2 Recently Viewed) — validate scenarios 2–3.
4. Phase 5 (US3 Curation) + Phase 6 (US6 Bestsellers) + Phase 7 (US5 Trending) — validate scenarios 4–6.
5. Phase 8 (US7 Personalized) + Phase 9 (Cross-cutting) — validate scenarios 7–8; close out RecommendationEngine end to end.
