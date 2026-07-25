# Tasks: Core Module — Vendor Surface

**Input**: Design documents from `/specs/062-core-vendor-surface/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII requires feature-test coverage through guard + permission middleware. Each story phase has a feature-test task.

**Organization**: Tasks are grouped by user story from spec.md. This is an IMPLEMENT spec with no new entities/migrations — all tasks add a vendor-facing HTTP surface (routes, controllers, resources, ACL config) that delegates to the service interfaces bound in `022-core-audit`.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies on incomplete tasks)
- **[Story]**: US1 = Vendor reads Colors (P1, REQ-062-001), US2 = Vendor reads Tags + Config (P1, REQ-062-002/003), US3 = Vendor presigned upload (P1, REQ-062-004), US4 = Authorization & RBAC infrastructure (P1, REQ-062-005/006 — the foundational gate every route depends on)
- All paths are module-relative under `Modules/Core/`

## Path Conventions

- Controllers: `Modules/Core/App/Http/Controllers/Vendor/`
- Resources: `Modules/Core/App/resources/Vendor/<Entity>/`
- Routes: `Modules/Core/routes/vendor-api.php`
- Config: `Modules/Core/config/vendor_acl.php`
- Tests: `Modules/Core/tests/Feature/`

---

## Phase 1: Setup

**Purpose**: Confirm the starting state and branch hygiene before adding the vendor surface.

- [X] T001 Confirm current branch is `062-core-vendor-surface` and the `022-core-audit` work (service interfaces, `vendor_acl` prerequisite) is present in the tree (`git status`, `git log`). The vendor controllers depend on the `ColorServiceInterface`/`TagServiceInterface`/`CoreConfigServiceInterface`/`PresignedUploadServiceInterface` bound in `022-core-audit`.
- [X] T002 [P] Confirm `Modules/Core/routes/vendor-api.php` is an empty stub (only `<?php` + namespace `use` lines) and `Modules/Core/App/Http/Controllers/Vendor/` contains only `.gitkeep` — the baseline before this feature adds routes/controllers.

---

## Phase 2: Foundational — Authorization & RBAC Infrastructure (US4)

**Purpose**: The vendor permission catalog and its merge into the platform registry MUST exist before any vendor route can carry a valid `vendorPermission:<key>` check.

**⚠️ CRITICAL**: No vendor route can be registered with a `vendorPermission` middleware referencing a key that isn't in `vendor_acl.php` — the keys would silently never match. This phase ships the catalog first.

**Independent Test**: `config('vendor-acl')` contains the `colors`, `tags`, `configs`, and `uploads` groups with the four `vendor.*` keys.

- [X] T003 [US4] Create `Modules/Core/config/vendor_acl.php` in the canonical grouped form (`name`/`sort`/`permissions[]`) with four groups — `colors` (`vendor.colors.show`), `tags` (`vendor.tags.show`), `configs` (`vendor.configs.show`), `uploads` (`vendor.uploads.generate`). Mirror `Modules/Product/config/vendor_acl.php`.
- [X] T004 [US4] Add a `mergeConfigFrom(module_path('Core', 'config/vendor_acl.php'), 'vendor-acl')` line to `Modules/Core/App/Providers/CoreServiceProvider.php::registerConfig()` so the vendor catalog is merged into the platform `vendor-acl` config key (mirrors how `acl`/`tenant_acl` are already merged there).
- [X] T005 [P] [US4] Add the four vendor ACL display-name translation keys (`vendor.colors`, `vendor.tags`, `vendor.configs`, `vendor.uploads` + their `.show`/`.generate` children) to `Modules/Core/lang/en/app.php` under a new `vendor-acl` section, and the matching Arabic translations in `Modules/Core/lang/ar/app.php`.

**Checkpoint**: The vendor permission catalog exists and is resolvable — US1/US2/US3 routes can now reference real keys.

---

## Phase 3: US1 — Vendor reads Colors (Priority: P1) 🎯 MVP

**Goal**: A vendor admin can list and look up colors through `api/vendor/v1/colors[/{id}]`, gated by `vendor.colors.show`.

**Independent Test**: Authenticated vendor admin with `vendor.colors.show` gets 200 on `GET /api/vendor/v1/colors` and `GET /api/vendor/v1/colors/{id}`; without the grant, denied; unauthenticated → 401.

### Implementation for User Story 1

- [X] T006 [P] [US1] Create `Modules/Core/App/resources/Vendor/Color/ColorResource.php` mirroring `Modules/Core/App/resources/Admin/Color/ColorResource.php` (fields: `id`, `code`, `title`, `translations`).
- [X] T007 [P] [US1] Create `Modules/Core/App/resources/Vendor/Color/ColorCollection.php` mirroring `Modules/Core/App/resources/Admin/Color/ColorCollection.php` (paginated wrapper).
- [X] T008 [US1] Create `Modules/Core/App/Http/Controllers/Vendor/ColorController.php` extending `Modules\BaseModule\App\Http\Controllers\BaseController`: constructor sets `$guard = 'vendor-api'`, `Auth::setDefaultDriver($guard)`, applies `auth:vendor-api` + `vendorPermission:vendor.colors.show` to `index`/`show`, injects `Modules\Core\App\Contracts\ColorServiceInterface`. Implement `index()` (delegate to `handleIndex`, `indexWith: ['translations']`, filter on `title`/`code`) and `show()` (delegate to `handleShow`, `showWith: ['translations']`). Mirror `Modules/Core/App/Http/Controllers/Admin/ColorController.php` minus the write actions.
- [X] T009 [US1] Register the Color vendor routes in `Modules/Core/routes/vendor-api.php` inside a `Route::prefix('v1')->name('vendor-api.')->group(...)` block: `GET /colors` → `vendor-api.colors.index`, `GET /colors/{id}` → `vendor-api.colors.show`, controller `Vendor\ColorController`.
- [X] T010 [US1] Feature test `Modules/Core/tests/Feature/VendorColorReadTest.php`: 200 + payload shape with `vendor.colors.show`; permission-denied without it; 401 unauthenticated. Uses `RefreshDatabase` + `actingAs($vendorAdmin, 'vendor-api')`.

**Checkpoint**: Vendor Color reads work end-to-end through guard + permission. MVP delivered.

---

## Phase 4: US2 — Vendor reads Tags + Storefront Config (Priority: P1)

**Goal**: A vendor admin can list tags and read the `general`+`contacts` storefront config, gated by `vendor.tags.show` / `vendor.configs.show`.

**Independent Test**: Authenticated vendor admin with the grants gets 200 on `GET /api/vendor/v1/tags` and `GET /api/vendor/v1/configs`; the config response contains **only** `general`+`contacts` sections (no `credentials`/`mobile`/`terms`); denied without the grants.

### Implementation for User Story 2

- [X] T011 [P] [US2] Create `Modules/Core/App/resources/Vendor/Tag/TagResource.php` mirroring `Modules/Core/App/resources/Admin/Tag/TagResource.php`.
- [X] T012 [P] [US2] Create `Modules/Core/App/resources/Vendor/Tag/TagCollection.php` mirroring `Modules/Core/App/resources/Admin/Tag/TagCollection.php`.
- [X] T013 [US2] Create `Modules/Core/App/Http/Controllers/Vendor/TagController.php` extending `BaseController`: `auth:vendor-api` + `vendorPermission:vendor.tags.show` on `index`, inject `TagServiceInterface`, implement `index()` delegating to `handleIndex` (filter on `search`/`isActive`). Read-only (no store/update/destroy).
- [X] T014 [US2] Create `Modules/Core/App/Http/Controllers/Vendor/CoreConfigController.php` extending `App\Http\Controllers\Controller` (like the other `CoreConfigController`s, since config isn't a CRUD entity): `auth:vendor-api` + `vendorPermission:vendor.configs.show` on `index`, inject `CoreConfigServiceInterface`, implement `index()` calling `getWebClientConfigs()` and returning `successResponse($data)`. **Must call `getWebClientConfigs()`** (returns general+contacts only) — never `getConfigs()` (which returns the full admin set including credentials).
- [X] T015 [US2] Register the Tag + Config vendor routes in `Modules/Core/routes/vendor-api.php`: `GET /tags` → `vendor-api.tags.index` (`Vendor\TagController`); `GET /configs` → `vendor-api.configs.index` (`Vendor\CoreConfigController`).
- [X] T016 [US2] Feature test `Modules/Core/tests/Feature/VendorTagAndConfigReadTest.php`: 200 on tags list with grant; 200 on config with grant AND assert the response has **no** `credentials`/`mobile`/`terms` keys (security check); permission-denied without the grants; 401 unauthenticated.

**Checkpoint**: Vendor reference-data reads (Tags + Config) complete; config leakage is regression-tested.

---

## Phase 5: US3 — Vendor presigned upload (Priority: P1)

**Goal**: A vendor admin can generate a presigned S3 upload URL (single + batch) through `api/vendor/v1/presigned-upload`, gated by `vendor.uploads.generate`. Reuses the existing generic key shape (no service change per Q2).

**Independent Test**: Authenticated vendor admin with `vendor.uploads.generate` gets 200 + `{upload_url, s3_key, expires_at, file_name, file_type}` on single and `{files[], expires_at, count}` on batch, identical shape to `api/admin/v1/presigned-upload`; denied without the grant; 401 unauthenticated.

### Implementation for User Story 3

- [X] T017 [P] [US3] Create `Modules/Core/App/Http/Requests/Vendor/PresignedUpload/GeneratePresignedUploadRequest.php` extending `Modules\Core\App\Http\Requests\PresignedUpload\BaseGeneratePresignedUploadRequest` (no rule overrides needed — inherits the `upload_group_uuid`/`model`/`file_name`/`file_type`/`files[]` rules and model allowlist). Mirror `Modules/Core/App/Http/Requests/Admin/PresignedUpload/GeneratePresignedUploadRequest.php`.
- [X] T018 [US3] Create `Modules/Core/App/Http/Controllers/Vendor/PresignedUploadController.php` mirroring `Modules/Core/App/Http/Controllers/Admin/PresignedUploadController.php`: constructor applies `auth:vendor-api` + `vendorPermission:vendor.uploads.generate` on `generate`, injects `PresignedUploadServiceInterface`; `generate()` reads `upload_group_uuid`/`model`/`files`/`file_name`/`file_type`, calls `generateBatch` for arrays else `generateSingle`, returns the same response shape. Catch `\InvalidArgumentException` → 400, `\Exception` → 500, identical to the admin controller.
- [X] T019 [US3] Register the presigned-upload vendor route in `Modules/Core/routes/vendor-api.php`: `POST /presigned-upload` → `vendor-api.presigned-upload.generate` (`Vendor\PresignedUploadController`).
- [X] T020 [US3] Feature test `Modules/Core/tests/Feature/VendorPresignedUploadTest.php`: 200 + single-result shape with `vendor.uploads.generate`; 200 + batch shape; permission-denied without the grant; 401 unauthenticated. (S3 presigning is a local crypto op — no live S3 call; ensure `filesystems.disks.s3` config is present in the test env.)

**Checkpoint**: All four vendor endpoints functional. US1+US2+US3 complete.

---

## Phase 6: Polish & Cross-Cutting Concerns

**Purpose**: Consistency, regression safety, and documentation.

- [X] T021 [P] Run `./vendor/bin/pint` against all new/modified `Modules/Core` files (controllers, resources, config, routes, requests, tests).
- [X] T022 Run `specs/062-core-vendor-surface/quickstart.md` scenarios 1–6 end-to-end (route inventory via `php artisan route:list --path=api/vendor/v1`; config-merge check via `config('vendor-acl')`; payload-shape parity with admin surface).
- [X] T023 [P] Run the existing `022-core-audit` Core tests (`CoreConfigServiceComplianceTest`, `PresignedUploadAuthorizationTest`, `WeekDayEnumTest`) + the new vendor tests — all must pass, confirming zero regression on the admin/tenant/user surfaces.
- [X] T024 Update `documentation/modules/core.md` to document the new vendor surface: add the 5 vendor endpoints to the endpoint inventory, add the `vendor_acl.php` permission catalog, and note the deferred `ResolveVendorTenantMiddleware` / vendor-scoped S3-key follow-ups (per spec Out of Scope).
- [ ] T025 Update `specs/SPEC-KIT-BACKLOG.md` row for `062-core-vendor-surface` to `issued` once GitHub issues are created (via `/speckit.taskstoissues`).

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies — confirms baseline.
- **Foundational — US4 (Phase 2)**: Depends on Setup. **BLOCKS US1/US2/US3** — vendor routes reference `vendor_acl.php` keys, so the catalog must exist first.
- **US1/US2/US3 (Phases 3–5)**: Each depends on Phase 2 (the ACL catalog). US1/US2/US3 are independent of each other and can run in parallel once Phase 2 lands.
- **Polish (Phase 6)**: Depends on all three story phases being complete.

### User Story Dependencies

- **US4 (Foundational)**: prerequisite for all routes — must land first.
- **US1 (Colors)**: depends on US4 only.
- **US2 (Tags + Config)**: depends on US4 only.
- **US3 (Presigned upload)**: depends on US4 only.
- No cross-dependencies between US1/US2/US3 (different controllers/resources/routes).

### Within Each User Story

- Resources before controllers (controllers reference resource classes).
- Controllers before routes (routes reference controller methods).
- Routes before feature tests (tests hit registered routes).

### Parallel Opportunities

- T002, T005 can run during/alongside the foundational phase (different files).
- T006, T007 (Color resources) run in parallel.
- T011, T012 (Tag resources) run in parallel.
- US1, US2, US3 phases can be staffed in parallel by three developers once Phase 2 (US4) lands.
- T021 (pint), T023 (regression tests), T024 (docs) run in parallel during Polish.

---

## Implementation Strategy

### MVP First (US4 + US1)

1. Complete Phase 1 (Setup) + Phase 2 (US4 — ACL catalog).
2. Complete Phase 3 (US1 — Vendor Color reads).
3. **STOP and VALIDATE** using quickstart.md Scenario 1 — a vendor can read colors through `vendor-api`.
4. Then proceed US2 → US3 → Polish.

### Incremental Delivery

Each story (US1 → US2 → US3) is independently testable and does not block the others except through the shared Foundational (US4) phase. A reviewer can approve/merge them as separate commits in the listed order.

---

## Notes

- This feature depends on `022-core-audit` being present in the tree (the service interfaces + `vendor_acl` merge pattern come from it). T001 verifies this.
- The vendor config read (T014) MUST call `getWebClientConfigs()` — calling `getConfigs()` would leak the `credentials` section to vendors. T016's security assertion guards this.
- The presigned-upload vendor endpoint (T018) reuses the generic S3 key shape unchanged — vendor-scoped key namespacing is a deferred follow-up (spec Clarifications Q2), NOT a task here.
- No tenant-resolution middleware is added (spec Clarifications Q1) — vendor endpoints require only `vendor-api` auth + permission.
- All tasks touch only `Modules/Core/` (plus `phpunit.xml` already updated in 022) — no `app/` business logic.
