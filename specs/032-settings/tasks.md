# Tasks: Settings Module — Implementation Spec

**Input**: Design documents from `/specs/032-settings/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII, built in from the start (new module).

**Organization**: US1 = Platform Settings (Admin), US2 = Tenant Settings, US3 = Vendor-Tenant Read-Only Settings, US4 = Feature Flags, US5 = Caching and Auditing (cross-cutting, woven into US1-3), US6 = Encryption.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `032-settings` and working tree is clean (`git status`)
- [ ] T002 Delete the scaffold stub `Modules/Settings/App/Http/Controllers/User/SettingsController.php` and its empty `user-api.php` route registration (wrong-guard scaffold, replaced by the three real surfaces)
- [ ] T003 Add `Modules/Settings/tests` test suite entry to `phpunit.xml`
- [ ] T004 Create `Modules/Settings/config/{acl.php,tenant_acl.php,vendor_acl.php}` registering `settings.platform.*`, `settings.tenant.*`, `settings.feature-flags.*` (admin), `settings.*` (tenant), `settings.show` (vendor, read-only)

---

## Phase 2: Foundational (blocking prerequisites)

- [ ] T005 Write migration `create_platform_settings_table.php`: `key` (unique), `type`, `value`, `is_encrypted`, `section`, polymorphic `created_by`/`updated_by`, correct `down()`
- [ ] T006 Write migration `create_tenant_settings_table.php`: `tenant_id` (unique FK cascade), `currency_id` (nullable FK), `timezone`, `tax_mode`, `marketplace_enabled`, `guest_checkout_enabled`, `return_window_days`, polymorphic audit columns, correct `down()`
- [ ] T007 Write migration `create_feature_flags_table.php`: nullable `tenant_id` (FK cascade), `key`, `is_enabled`, unique `(tenant_id, key)`, polymorphic audit columns, correct `down()`
- [ ] T008 [P] Create `Modules/Settings/App/Models/{PlatformSetting,TenantSetting,FeatureFlag}.php` with `Filterable`/`modelFilter()`, `TracksUserActionsTrait`, `encrypted` cast on `PlatformSetting.value` when `is_encrypted`
- [ ] T009 [P] Create `Modules/Settings/App/Filters/{PlatformSettingFilter,TenantSettingFilter}.php`
- [ ] T010 Create the typed-key validation registry (array of `key => [type, allowed values]`) consumed by both Platform and Tenant setting Form Requests (depends on T008)
- [ ] T011 Create `Modules/Settings/App/Contracts/{PlatformSettingServiceInterface,TenantSettingServiceInterface,FeatureFlagServiceInterface}.php` and their Service/Repository implementations, extending `CustomBaseRepository`; register bindings in `Modules/Settings/App/Providers/SettingsServiceProvider.php` (depends on T008)

**Checkpoint**: Foundational entities and layering exist; no endpoints yet.

---

## Phase 3: US1 — Platform Settings (Admin)

**Goal**: Admin can read/write typed platform settings.

**Independent Test**: Unregistered key or wrong-typed value on write → 422; valid write reflected immediately on read.

- [ ] T012 [US1] Create `Modules/Settings/App/Http/Requests/Admin/Settings/UpdatePlatformSettingRequest.php` validating against the typed registry (depends on T010)
- [ ] T013 [US1] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`: `platform()`/`updatePlatform()` actions, cache read-through + write-invalidation (REQ-032-006)
- [ ] T014 [US1] Register `admin-api` routes (`GET|PUT /settings/platform`) in `Modules/Settings/routes/admin-api.php`
- [ ] T015 [US1] Feature test: unregistered key → 422; wrong type → 422; valid write reflected on next read; audit entry created, in `Modules/Settings/tests/Feature/PlatformSettingsControllerTest.php`

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Tenant Settings

**Goal**: Tenant Admins manage their own settings; Platform Admins can view/override any tenant's.

**Independent Test**: Tenant surface always resolves own `tenant_id` from guard context; Admin surface can target any tenant by ID.

- [ ] T016 [US2] Create `Modules/Settings/App/Http/Requests/{Admin,Tenant}/Settings/UpdateTenantSettingRequest.php`
- [ ] T017 [US2] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`'s `tenant($id)`/`updateTenant($id)` actions (any tenant, Admin-scoped) and `Modules/Settings/App/Http/Controllers/Tenant/SettingsController.php`'s `show()`/`update()` actions (own tenant only, resolved from guard context, never the request body) (depends on T011)
- [ ] T018 [US2] Register routes: `GET|PUT /settings/tenants/{id}` (admin-api), `GET|PUT /settings` (tenant-api)
- [ ] T019 [US2] Create `Modules/Settings/App/Providers/EventServiceProvider.php` listener on `Tenant`'s `created` event, creating a `TenantSetting` row seeded from `PlatformSetting` defaults (REQ-032-003) (depends on T011)
- [ ] T020 [US2] Write a one-time console command/seeder backfilling `TenantSetting` rows for any pre-existing tenants created before this module existed
- [ ] T021 [US2] Feature test: tenant admin `GET|PUT /settings` always resolves own tenant, cross-tenant ID in the body is ignored/rejected; admin surface can target any tenant; new tenant creation auto-seeds a `TenantSetting` row, in `Modules/Settings/tests/Feature/TenantSettingsControllerTest.php` (depends on T017-T019)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Vendor-Tenant Read-Only Settings

**Goal**: Vendor Admins read (never write) their commission/payout terms for the active, approved workspace.

**Independent Test**: Dual-scope enforced via the reused `specs/030-vendor-audit` middleware; non-approved workspace → 404.

- [ ] T022 [US3] Create `Modules/Settings/App/Http/Controllers/Vendor/SettingsController.php`'s `tenantContext()` action, reading commission/payout data from the existing `tenant_vendors` table (via a read-only call into `Modules/Vendor`'s Repository or a shared contract — decided by whichever cross-module access pattern the reference modules use), scoped by the vendor-tenant middleware's resolved context
- [ ] T023 [US3] Register the `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` on this route and register `GET /settings/tenant-context` in `Modules/Settings/routes/vendor-api.php`
- [ ] T024 [US3] Feature test: approved workspace returns correct commission/payout data; non-approved/wrong `X-Tenant-ID` returns 404; no write endpoint exists for this surface, in `Modules/Settings/tests/Feature/VendorSettingsControllerTest.php` (depends on T022, T023)

**Checkpoint**: US3 complete.

---

## Phase 6: US4 — Feature Flags

**Goal**: Boolean flags evaluable per tenant with platform-wide fallback.

**Independent Test**: Tenant-specific override wins over platform default; other tenants get the platform default.

- [ ] T025 [US4] Implement `FeatureFlagService::isEnabled(string $key, ?int $tenantId, $actor): bool` — checks tenant-specific row first, falls back to the `tenant_id = null` platform-wide row (depends on T011)
- [ ] T026 [US4] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`'s `featureFlags()`/`updateFeatureFlag($key)` actions
- [ ] T027 [US4] Register `GET /settings/feature-flags`, `PUT /settings/feature-flags/{key}` (admin-api) in `Modules/Settings/routes/admin-api.php`
- [ ] T028 [US4] Feature test: tenant-specific override vs. platform-default fallback behavior, in `Modules/Settings/tests/Feature/FeatureFlagServiceTest.php` (depends on T025)

**Checkpoint**: US4 complete.

---

## Phase 7: US6 — Encryption

**Goal**: Encrypted settings never leak plaintext outside Admin.

- [ ] T029 [US6] Apply Laravel's `encrypted` Eloquent cast conditionally on `PlatformSetting.value` when `is_encrypted=true` (verify cast works correctly alongside the typed-value registry's other types)
- [ ] T030 [US6] Ensure non-admin API Resources never expose an encrypted setting's plaintext value (mask or omit — confirmed at task time against the finalized Resource design)
- [ ] T031 [US6] Feature test: encrypted setting's raw DB column is not plaintext; non-admin responses never include the plaintext value, in `Modules/Settings/tests/Feature/PlatformSettingsControllerTest.php` (depends on T029, T030)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T032 [P] Run `./vendor/bin/pint` against all new `Modules/Settings` files
- [ ] T033 Run `specs/032-settings/quickstart.md` scenarios 1–6 end-to-end
- [ ] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `032-settings` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **Foundational (Phase 2)**: Must complete before any user story phase — all stories depend on the entities/layering existing.
- **US1 (Phase 3)**: Depends on Foundational.
- **US2 (Phase 4)**: Depends on Foundational; independent of US1.
- **US3 (Phase 5)**: Depends on Foundational and on `specs/030-vendor-audit`'s middleware existing (cross-spec dependency).
- **US4 (Phase 6)**: Depends on Foundational; independent of US1-3.
- **US6 (Phase 7)**: Depends on US1 (Platform settings must exist for encryption to apply to).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → Foundational → US1 (Platform Settings) → US2 (Tenant Settings) — the core typed-registry capability most other modules will eventually depend on.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (Vendor read) → US4 (Feature Flags) → US6 (Encryption) — can proceed in any order once the foundational layer is validated.
