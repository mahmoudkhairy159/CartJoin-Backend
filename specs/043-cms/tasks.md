# Tasks: Cms Module — Implementation

**Input**: Design documents from `/specs/043-cms/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module, Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Page CRUD and Lifecycle, US2 = Content Blocks, US3 = Navigation Menus, US4 = Public Read Access, US5 = Platform Moderation, US6 = RBAC and Response Conventions, US7 = Test Coverage.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `043-cms` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Cms/tests` test suite entry to `phpunit.xml`
- [ ] T003 Verify `cms_pages` migration for an existing `status` column; write an additive migration only if genuinely missing

---

## Phase 2: US1 — Page CRUD and Lifecycle

- [ ] T004 [US1] Create `Modules/Cms/App/Enums/CmsPageStatus.php` (`draft`/`published`/`archived`) with standard helper set
- [ ] T005 [US1] Create `Modules/Cms/App/Contracts/{CmsPageServiceInterface,CmsPageRepositoryInterface}.php`
- [ ] T006 [US1] Create `Modules/Cms/App/Repositories/CmsPageRepository.php` extending `BaseRepository`, with a published-only query scope for public reads
- [ ] T007 [US1] Create `Modules/Cms/App/Services/CmsPageService.php`: CRUD, per-`(tenant_id, locale, slug)` uniqueness, `draft→published→archived` transitions
- [ ] T008 [P] [US1] Create `Modules/Cms/App/Http/Requests/Tenant/CmsPage/{Store,Update}CmsPageRequest.php` with `failedValidation()` override
- [ ] T009 [P] [US1] Create `Modules/Cms/App/Http/Controllers/Tenant/CmsPageController.php` with `publish`/`archive` actions
- [ ] T010 [P] [US1] Create `Modules/Cms/App/Http/Controllers/Admin/CmsPageController.php` (cross-tenant read)
- [ ] T011 [US1] Create `Modules/Cms/App/Http/Resources/{Admin,Tenant}/CmsPage/{CmsPageResource,BaseCmsPageResource,CmsPageCollection}.php`
- [ ] T012 [US1] Wire routes in `admin-api.php`/`tenant-api.php`; register bindings in `CmsServiceProvider`
- [ ] T013 [US1] Feature test: lifecycle transitions and per-tenant slug uniqueness, in `Modules/Cms/tests/Feature/CmsPageControllerTest.php` (depends on T003-T012)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Content Blocks

- [ ] T014 [US2] Create `Modules/Cms/App/Contracts/ContentBlockServiceInterface.php`, `Repositories/ContentBlockRepository.php`, `Services/ContentBlockService.php` (key-based lookup)
- [ ] T015 [P] [US2] Create `Modules/Cms/App/Http/Requests/Tenant/ContentBlock/{Store,Update}ContentBlockRequest.php`
- [ ] T016 [P] [US2] Create `Modules/Cms/App/Http/Controllers/Tenant/ContentBlockController.php`
- [ ] T017 [US2] Create Resources and wire routes/bindings (mirrors T011-T012)
- [ ] T018 [US2] Feature test: content block key+locale resolution, in `Modules/Cms/tests/Feature/ContentBlockControllerTest.php` (depends on T014-T017)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Navigation Menus

- [ ] T019 [US3] Create `Modules/Cms/App/Contracts/NavigationMenuServiceInterface.php`, `Repositories/NavigationMenuRepository.php`, `Services/NavigationMenuService.php` (ordered item management, polymorphic link resolution)
- [ ] T020 [P] [US3] Create `Modules/Cms/App/Http/Requests/Tenant/NavigationMenu/{Store,Update}NavigationMenuRequest.php` (including nested item validation)
- [ ] T021 [P] [US3] Create `Modules/Cms/App/Http/Controllers/Tenant/NavigationMenuController.php`
- [ ] T022 [US3] Create Resources (including nested item serialization) and wire routes/bindings
- [ ] T023 [US3] Feature test: item ordering and link-target resolution (page/category/external URL), in `Modules/Cms/tests/Feature/NavigationMenuControllerTest.php` (depends on T019-T022)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Public Read Access

- [ ] T024 [US4] Rewrite `Modules/Cms/App/Http/Controllers/User/CmsController.php` as a real, guard-free API controller (remove `auth:user-api`, remove Blade-view stubs)
- [ ] T025 [US4] Wire tenant resolution via domain/subdomain (matching `Modules/Tenant`'s existing mechanism) for the public surface
- [ ] T026 [US4] Wire published-only filtering across pages/content-blocks/menus on the public surface
- [ ] T027 [US4] Feature test: guest access to published content succeeds; draft/archived/cross-tenant returns 404, in `Modules/Cms/tests/Feature/CmsPublicReadTest.php` (depends on T024-T026)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Platform Moderation

- [ ] T028 [US5] Add a `moderate`/force-archive action to `Admin/CmsPageController.php`, bypassing the tenant's normal transition rules
- [ ] T029 [US5] Feature test: Platform Admin can force-archive any tenant's page; the change is reflected on the tenant's next view (depends on T028)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — RBAC and Response Conventions

- [ ] T030 [US6] Create `Modules/Cms/config/acl.php` registering `cms-pages.*`, `content-blocks.*`, `navigation-menus.*` keys
- [ ] T031 [P] [US6] Create `Modules/Cms/config/tenant_acl.php` with the tenant-scoped equivalent keys
- [ ] T032 [US6] Register both configs in `CmsServiceProvider::registerConfig()`; wire `permission:`/`tenantPermission:` middleware on all Admin/Tenant routes (depends on T030-T031)

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Test Coverage

- [ ] T033 [P] [US7] Consolidate all feature tests into a coherent suite; confirm `php artisan test Modules/Cms` passes end-to-end
- [ ] T034 [US7] Add explicit 401/403/422 coverage across Admin/Tenant CRUD (depends on T013, T018, T023)

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T035 [P] Run `./vendor/bin/pint` against all new `Modules/Cms` files
- [ ] T036 Run `specs/043-cms/quickstart.md` scenarios 1–6 end-to-end
- [ ] T037 Update `specs/SPEC-KIT-BACKLOG.md` row for `043-cms` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Depends on T003.
- **US2 (Phase 3)**: Independent of US1 (separate entity), can proceed in parallel.
- **US3 (Phase 4)**: Independent of US1/US2, can proceed in parallel; its link-target resolution references `CmsPage` (US1) and `Category` (external module, already built).
- **US4 (Phase 5)**: Depends on US1-US3 (needs all three entity types to expose published-only reads).
- **US5 (Phase 6)**: Depends on US1 (extends `CmsPageController`).
- **US6 (Phase 7)**: Can proceed in parallel with US1-US3 once routes/controllers exist.
- **US7 (Phase 8)**: Depends on T002 and all prior test tasks.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (page CRUD/lifecycle) — the core content type.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 + US3 (content blocks, navigation menus) — can proceed in parallel.
4. US4 (public read access) — ties all three entity types together for the guest-facing surface.
5. **STOP and VALIDATE** with quickstart.md scenarios 2–4.
6. US5/US6/US7 — moderation, RBAC, consolidated test coverage.
