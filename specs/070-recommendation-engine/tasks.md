# Tasks: RecommendationEngine Module — Implementation

**Input**: Design documents from `/specs/070-recommendation-engine/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Related Products, US2 = Recently Viewed, US3 = Tenant Curation, US4 = Not-Yet-Available Types, US5 = Public Access.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `070-recommendation-engine` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/RecommendationEngine/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/RecommendationEngine/App/Enums/{ProductRelationType,RecommendationExclusionScope}.php` — backed enums with the standard helper set

---

## Phase 2: US1 — Related Products

**Goal**: Served related-product recommendations always reflect live product status.

- [ ] T004 [US1] Create migration `product_relations`
- [ ] T005 [US1] Create `Modules/RecommendationEngine/App/Contracts/RecommendationServiceInterface.php`
- [ ] T006 [US1] Create `Modules/RecommendationEngine/App/Repositories/ProductRelationRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Create `Modules/RecommendationEngine/App/Jobs/RelatedProductsJob.php` (nightly, per tenant) — computes category/attribute similarity, replaces `type = similar` rows
- [ ] T008 [US1] Implement `RecommendationService::forProduct()` — reads precomputed rows, re-validates each candidate's live published/stock/vendor-approval status, applies exclusions
- [ ] T009 [US1] Feature test: a product that sold out after the nightly job ran never appears in a served response, in `Modules/RecommendationEngine/tests/Feature/RelatedProductsTest.php` (depends on T004-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Recently Viewed

**Goal**: A capped, deduped, TTL'd Redis list per (tenant, user/session).

- [ ] T010 [US2] Implement `RecommendationService::recordView()` — pushes to `tenant:{id}:user:{id}:recently_viewed`, capped, deduped, 30-day TTL
- [ ] T011 [US2] Implement `RecommendationService::recentlyViewed()` — reads the Redis list, applies the same live-status re-validation as REQ-070-001
- [ ] T012 [US2] Feature test: repeated views of the same product don't duplicate; the list respects its cap; an entry expires after TTL, in `Modules/RecommendationEngine/tests/Feature/RecentlyViewedTest.php` (depends on T010-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Tenant Curation

**Goal**: A tenant's pin/exclude choices always override computed scores.

- [ ] T013 [US3] Create migration `recommendation_exclusions`
- [ ] T014 [US3] Create `Modules/RecommendationEngine/App/Repositories/RecommendationExclusionRepository.php`
- [ ] T015 [US3] Implement `RecommendationService::pin()` (writes `type = curated`) and `exclude()` — both respected by `forProduct()`'s filtering
- [ ] T016 [US3] Feature test: an excluded product never appears in the scoped rail; a pinned product appears even without a computed score, but is still live-status-re-validated, in `Modules/RecommendationEngine/tests/Feature/CurationTest.php` (depends on T013-T015)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Not-Yet-Available Types

**Goal**: Frequently-bought-together and personalized picks never query nonexistent order data.

- [ ] T017 [US4] Implement `RecommendationService::frequentlyBoughtTogether()`/`personalized()` — always return `{available: false, reason: 'not_yet_implemented'}`
- [ ] T018 [US4] Feature test: both endpoints return the stable unavailable shape, never a crash or fabricated data, in `Modules/RecommendationEngine/tests/Feature/ServeTimeRevalidationTest.php` (depends on T017)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Public Access

**Goal**: Guests can see related-products and recently-viewed rails without authentication.

- [ ] T019 [US5] Replace `Modules/RecommendationEngine/App/Http/Controllers/User/RecommendationEngineController.php`'s stub with real endpoints; remove the blanket `auth:user-api` middleware, applying it only to the personalized-picks action
- [ ] T020 [US5] Feature test: an unauthenticated request to related-products/recently-viewed succeeds; an unauthenticated request to personalized-picks is rejected (401), in `Modules/RecommendationEngine/tests/Feature/PublicAccessTest.php` (depends on T019)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T021 Create `Modules/RecommendationEngine/config/tenant_acl.php` registering `recommendations.manage`
- [ ] T022 Register configs + bind `RecommendationServiceInterface` in `RecommendationEngineServiceProvider`
- [ ] T023 Create `Modules/RecommendationEngine/App/Http/Controllers/Tenant/RecommendationController.php` (curation, performance view) and wire `user-api.php`/`tenant-api.php`
- [ ] T024 Create `Modules/RecommendationEngine/App/resources/{User,Tenant}/*Resource*.php`
- [ ] T025 Feature test: guard + permission matrix, in `Modules/RecommendationEngine/tests/Feature/RecommendationControllerTest.php` (depends on T021-T024)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T026 [P] Run `./vendor/bin/pint` against all new `Modules/RecommendationEngine` files
- [ ] T027 Run `specs/070-recommendation-engine/quickstart.md` scenarios end-to-end
- [ ] T028 Update `documentation/modules/recommendation-engine.md`'s stale "Scaffolded" status banner; keep the "Deferred — P3" note accurate for the still-deferred capabilities
- [ ] T029 Update `specs/SPEC-KIT-BACKLOG.md` row for `070-recommendation-engine` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational.
- **US2 (Phase 3)**: Independent of US1, can run in parallel.
- **US3 (Phase 4)**: Depends on US1 (curation filters apply to the same serving path).
- **US4 (Phase 5)**: Independent, can run in parallel.
- **US5 (Phase 6)**: Depends on US1/US2 (the endpoints being made public).
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (related products) → US2 (recently viewed) — the core, real-data-backed capabilities.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (curation) → US4 (not-yet-available types) → US5 (public access) → RBAC/Surfaces — validate with quickstart.md scenarios 3–4; this closes out RecommendationEngine end to end.
