# Tasks: Search Module — Implementation Spec

**Input**: Design documents from `/specs/037-search/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII; new module ships with test coverage from day one.

**Organization**: US1 = Product Search (guest/customer), US2 = Query Logging, US3 = Admin/Tenant Visibility, US4 = Test Coverage.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `037-search` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Search/tests` test suite entry to `phpunit.xml`
- [ ] T003 Write migration `create_search_query_logs_table.php` (tenant_id, query, result_count, filters_json, created_at; correct `down()`)
- [ ] T004 Create `Modules/Search/App/Models/SearchQueryLog.php`
- [ ] T005 [P] Create `Modules/Search/App/Contracts/SearchServiceInterface.php`
- [ ] T006 [P] Create `Modules/Search/App/Repositories/SearchQueryLogRepository.php` (extends `CustomBaseRepository`)
- [ ] T007 Create `Modules/Search/App/Services/SearchService.php` implementing `SearchServiceInterface`, injecting `Modules\Product\App\Contracts\ProductServiceInterface`
- [ ] T008 Bind `SearchServiceInterface` → `SearchService` in `Modules/Search/App/Providers/SearchServiceProvider.php`

---

## Phase 2: US1 — Product Search (guest/customer)

**Goal**: Guests and customers can search published products by keyword with filters and basic relevance ranking.

**Independent Test**: An unauthenticated request with `q=` returns tenant-scoped, published results ranked name-first.

- [ ] T009 [US1] Replace the stub `Modules/Search/App/Http/Controllers/User/SearchController.php` with a real `index()` action, resolving tenant via domain/subdomain context (no forced `auth:user-api`, mirroring `035-product-audit`'s fix)
- [ ] T010 [US1] Implement `SearchService::searchProducts()` calling `ProductServiceInterface`'s filter-forwarding method with `q`, `categoryId`, `brandId`, `minPrice`, `maxPrice`, `inStock` filters
- [ ] T011 [US1] Add name/slug-vs-description relevance ordering (`ORDER BY` match-location scoring) to the underlying query
- [ ] T012 [US1] Wire `Modules/Search/routes/user-api.php` to the real controller action (`GET /search/products`)
- [ ] T013 [US1] Feature test: keyword + filter combinations return correct, tenant-scoped, correctly-ranked results; unauthenticated request succeeds, in `Modules/Search/tests/Feature/SearchControllerTest.php` (depends on T009-T012)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Query Logging

**Goal**: Every search is logged asynchronously without adding response latency.

- [ ] T014 [US2] Create `Modules/Search/App/Jobs/LogSearchQueryJob.php` (queue: `default`)
- [ ] T015 [US2] Dispatch the job from `SearchService::searchProducts()` after computing the result set (tenant_id, query, result_count, filters_json)
- [ ] T016 [US2] Feature test: search response returns without waiting on the log write; a `search_query_logs` row appears after queue processing, with correct `result_count` (including 0 for no matches), in `Modules/Search/tests/Feature/SearchQueryLogTest.php` (depends on T014-T015)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Admin/Tenant Visibility

**Goal**: Tenant Admins see their own query log; Platform Admins see any tenant's.

- [ ] T017 [P] [US3] Create `Modules/Search/config/acl.php` (`search-query-log.show`) and `Modules/Search/config/tenant_acl.php` (`search-query-log.show`)
- [ ] T018 [US3] Replace the stub `Tenant/SearchController.php` with a real `queryLog()` action, scoped to the authenticated tenant, 404 on any cross-tenant attempt
- [ ] T019 [P] [US3] Replace the stub `Admin/SearchController.php` with a real `queryLog()` action, accepting an optional `tenant_id` filter
- [ ] T020 [US3] Wire `Modules/Search/routes/{tenant-api,admin-api}.php` to the real controller actions
- [ ] T021 [US3] Feature test: Tenant Admin sees only own tenant's log, 404 on cross-tenant; Admin sees any/all, in `Modules/Search/tests/Feature/SearchControllerTest.php` (depends on T017-T020)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Test Coverage Consolidation

- [ ] T022 [P] [US4] Write `Modules/Search/tests/Feature/SearchFilterTest.php` covering each filter dimension in isolation (category, brand, price range, stock)
- [ ] T023 Consolidate ranking-order assertions (builds on T013)

**Checkpoint**: US4 complete.

---

## Phase 6: Polish & Cross-Cutting Concerns

- [ ] T024 [P] Run `./vendor/bin/pint` against all new `Modules/Search` files
- [ ] T025 Run `specs/037-search/quickstart.md` scenarios 1–5 end-to-end
- [ ] T026 Update `specs/SPEC-KIT-BACKLOG.md` row for `037-search` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies; establishes the module skeleton.
- **US1 (Phase 2)**: Depends on Setup.
- **US2 (Phase 3)**: Depends on US1 (needs a result set to log).
- **US3 (Phase 4)**: Independent of US1/US2, but logically depends on US2's `SearchQueryLog` existing (Setup phase creates the model).
- **US4 (Phase 5)**: Depends on US1's implementation being complete.
- **Polish (Phase 6)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (product search) — the core, user-facing capability.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US2 (query logging) — needed before US3 has anything to show.
4. US3/US4 — visibility and coverage consolidation.
