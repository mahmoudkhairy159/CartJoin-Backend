# Tasks: Dashboard Module — Implementation

**Input**: Design documents from `/specs/063-dashboard/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Widget Registry and Resolution, US2 = Reference Widgets, US3 = Caching, US4 = Dual Vendor Scoping.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `063-dashboard` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Dashboard/tests` test suite entry to `phpunit.xml`
- [ ] T003 Remove `Modules/Dashboard/App/Http/Controllers/User/DashboardController.php` and empty `Modules/Dashboard/routes/user-api.php` (no User surface per doc's Actors table)
- [ ] T004 Create migration `Modules/Dashboard/Database/migrations/2026_07_10_xxxxxx_create_dashboard_widget_snapshots_table.php`

---

## Phase 2: US1 — Widget Registry and Resolution

**Goal**: A widget key resolves to either real data or an explicit, stable unavailable state — never a missing key.

- [ ] T005 [US1] Create `Modules/Dashboard/App/Models/DashboardWidgetSnapshot.php`
- [ ] T006 [US1] Create `Modules/Dashboard/App/Contracts/DashboardServiceInterface.php` — `getWidget()`
- [ ] T007 [US1] Implement `DashboardService::getWidget()`: dispatches to a registered resolver for known widget keys; returns `{available: false, reason: 'not_yet_implemented'}` for any other key
- [ ] T008 [US1] Feature test: a known widget key returns real data; an unknown/deferred key returns the stable unavailable shape, never a 404 or missing key, in `Modules/Dashboard/tests/Feature/WidgetResolutionTest.php` (depends on T005-T007)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Reference Widgets

**Goal**: The four currently-real widgets return numbers reproducible from their source data.

- [ ] T009 [US2] Implement `low_stock_count` resolver (Tenant + Vendor guards) querying `Modules\Inventory`'s tables directly
- [ ] T010 [US2] Implement `product_catalog_count` resolver (Tenant guard) querying `Modules\Product`'s tables directly
- [ ] T011 [US2] Implement `pending_approval_status` resolver (Vendor guard) querying `tenant_vendors.status`
- [ ] T012 [US2] Implement `open_support_tickets_count` resolver (Tenant guard) querying `Modules\SupportTicket`'s tables directly (correctly tenant-scoped per `062`)
- [ ] T013 [US2] Feature test: each of the four widgets' returned number matches a direct query against its source table for the same actor/tenant/period filter, in `Modules/Dashboard/tests/Feature/WidgetResolutionTest.php` (depends on T009-T012)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Caching

**Goal**: A cached widget response is served without re-querying within its TTL.

- [ ] T014 [US3] Wrap `getWidget()`'s resolver dispatch in `Cache::remember("dashboard:{$guard}:{$actorId}:{$tenantId}:{$vendorId}:{$widgetKey}:{$period}", 300, ...)`
- [ ] T015 [US3] Feature test: a second request for the same widget/actor/tenant/period within 5 minutes triggers zero additional queries (query-count assertion), in `Modules/Dashboard/tests/Feature/WidgetCachingTest.php` (depends on T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Dual Vendor Scoping

**Goal**: A Vendor Admin's widget data never crosses vendor or tenant boundaries.

- [ ] T016 [US4] Add dual-scoping (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved` check) to the Vendor-guard widget resolvers (`low_stock_count`, `pending_approval_status`)
- [ ] T017 [US4] Feature test: the same Vendor Admin's widget numbers differ across two tenant workspaces; a request for a non-`approved` vendor/tenant pair returns 404, not 403, in `Modules/Dashboard/tests/Feature/VendorScopingTest.php` (depends on T016)

**Checkpoint**: US4 complete.

---

## Phase 6: RBAC and Surfaces (cross-cutting)

- [ ] T018 Create `Modules/Dashboard/config/{acl,tenant_acl,vendor_acl}.php` registering `dashboard.show` (and `dashboard.platform-view`, gated but unused in this pass)
- [ ] T019 Register configs + bind `DashboardServiceInterface` in `DashboardServiceProvider`
- [ ] T020 Create `Modules/Dashboard/App/Http/Controllers/{Admin,Tenant,Vendor}/DashboardController.php` and wire `admin-api.php`/`tenant-api.php`/`vendor-api.php`
- [ ] T021 Create `Modules/Dashboard/App/resources/{Admin,Tenant,Vendor}/Dashboard/WidgetResource.php`
- [ ] T022 Feature test: guard + permission matrix (401/403) across all three surfaces, in `Modules/Dashboard/tests/Feature/DashboardControllerTest.php` (depends on T018-T021)

---

## Phase 7: Polish & Cross-Cutting Concerns

- [ ] T023 [P] Run `./vendor/bin/pint` against all new `Modules/Dashboard` files
- [ ] T024 Run `specs/063-dashboard/quickstart.md` scenarios end-to-end
- [ ] T025 Update `documentation/modules/dashboard.md`'s stale "Scaffolded" status banner; note the resolved MVP-widget-scope decision
- [ ] T026 Update `specs/SPEC-KIT-BACKLOG.md` row for `063-dashboard` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — the registry/resolution mechanism underlies everything.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US1/US2.
- **US4 (Phase 5)**: Depends on US2 (dual-scoping applies to the Vendor widgets already built).
- **RBAC/Surfaces (Phase 6)**: Depends on US1-US4.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (registry/resolution) → US2 (the four real widgets) — the core.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (caching) → US4 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenarios 2–3; this closes out Dashboard end to end.
