# Tasks: Settings Module — Implementation Spec

**Input**: Design documents from `/specs/032-settings/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII, built in from the start (new module).

**Status: all 34 tasks complete (2026-07-30).** Four tasks were completed differently from their original wording, because the codebase contradicted the spec's premise. Each is flagged inline below and explained in spec.md's "Implementation Corrections":

- **T006** — no `create_tenant_settings_table` migration was written; the table already exists in `Modules/Tenant`. Replaced by an additive `add_audit_columns_to_tenant_settings_table`.
- **T007** — the `unique(tenant_id, key)` index is present but cannot enforce platform-row uniqueness (SQL NULLs are distinct); that invariant lives in `FeatureFlagRepository::upsert()`.
- **T019** — implemented as an event Listener registered in Settings' own `EventServiceProvider`, not logic inside `Modules/Tenant`.
- **T029** — a conditional `encrypted` cast is not expressible in `$casts`; implemented as a registry-driven `value` accessor/mutator on `PlatformSetting`, with values masked on every surface.

**Added after the fact — REQ-032-009 (export/import), T035–T038**, originally Out of Scope, implemented on request 2026-07-30:

- [x] T035 [US7] `TenantSettingService::export()`/`import()` + `EXPORT_VERSION`; payload built from the registry, not the row
- [x] T036 [US7] `ImportTenantSettingRequest` (inline `settings` XOR `source_tenant_id`, registry validation, version check) + `TenantSettingExportResource`
- [x] T037 [US7] Admin `export`/`import` actions + routes + `settings.tenant.export`/`settings.tenant.import` ACL keys; tenant-surface `export` action + route + `settings.export` key (no import by design)
- [x] T038 [US7] `TenantSettingsExportImportTest` — 17 tests incl. the export→import→export round trip, which found and pinned the boolean-format bug

`php artisan test --testsuite=Settings` → **51 passed (130 assertions)**. Every other test suite was benchmarked before and after: identical pass/fail counts, so the pre-existing failures in Core/Tenant/TenantAdmin/Admin/Auth/User/Area/Pricing are unrelated to this work.

**Organization**: US1 = Platform Settings (Admin), US2 = Tenant Settings, US3 = Vendor-Tenant Read-Only Settings, US4 = Feature Flags, US5 = Caching and Auditing (cross-cutting, woven into US1-3), US6 = Encryption.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `032-settings` and working tree is clean (`git status`)
- [x] T002 Delete the scaffold stub `Modules/Settings/App/Http/Controllers/User/SettingsController.php` and its empty `user-api.php` route registration (wrong-guard scaffold, replaced by the three real surfaces)
- [x] T003 Add `Modules/Settings/tests` test suite entry to `phpunit.xml`
- [x] T004 Create `Modules/Settings/config/{acl.php,tenant_acl.php,vendor_acl.php}` registering `settings.platform.*`, `settings.tenant.*`, `settings.feature-flags.*` (admin), `settings.*` (tenant), `settings.show` (vendor, read-only)

---

## Phase 2: Foundational (blocking prerequisites)

- [x] T005 Write migration `create_platform_settings_table.php`: `key` (unique), `type`, `value`, `is_encrypted`, `section`, polymorphic `created_by`/`updated_by`, correct `down()`
- [x] T006 Write migration `create_tenant_settings_table.php`: `tenant_id` (unique FK cascade), `currency_id` (nullable FK), `timezone`, `tax_mode`, `marketplace_enabled`, `guest_checkout_enabled`, `return_window_days`, polymorphic audit columns, correct `down()`
- [x] T007 Write migration `create_feature_flags_table.php`: nullable `tenant_id` (FK cascade), `key`, `is_enabled`, unique `(tenant_id, key)`, polymorphic audit columns, correct `down()`
- [x] T008 [P] Create `Modules/Settings/App/Models/{PlatformSetting,TenantSetting,FeatureFlag}.php` with `Filterable`/`modelFilter()`, `TracksUserActionsTrait`, `encrypted` cast on `PlatformSetting.value` when `is_encrypted`
- [x] T009 [P] Create `Modules/Settings/App/Filters/{PlatformSettingFilter,TenantSettingFilter}.php`
- [x] T010 Create the typed-key validation registry (array of `key => [type, allowed values]`) consumed by both Platform and Tenant setting Form Requests (depends on T008)
- [x] T011 Create `Modules/Settings/App/Contracts/{PlatformSettingServiceInterface,TenantSettingServiceInterface,FeatureFlagServiceInterface}.php` and their Service/Repository implementations, extending `CustomBaseRepository`; register bindings in `Modules/Settings/App/Providers/SettingsServiceProvider.php` (depends on T008)

**Checkpoint**: Foundational entities and layering exist; no endpoints yet.

---

## Phase 3: US1 — Platform Settings (Admin)

**Goal**: Admin can read/write typed platform settings.

**Independent Test**: Unregistered key or wrong-typed value on write → 422; valid write reflected immediately on read.

- [x] T012 [US1] Create `Modules/Settings/App/Http/Requests/Admin/Settings/UpdatePlatformSettingRequest.php` validating against the typed registry (depends on T010)
- [x] T013 [US1] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`: `platform()`/`updatePlatform()` actions, cache read-through + write-invalidation (REQ-032-006)
- [x] T014 [US1] Register `admin-api` routes (`GET|PUT /settings/platform`) in `Modules/Settings/routes/admin-api.php`
- [x] T015 [US1] Feature test: unregistered key → 422; wrong type → 422; valid write reflected on next read; audit entry created, in `Modules/Settings/tests/Feature/PlatformSettingsControllerTest.php`

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Tenant Settings

**Goal**: Tenant Admins manage their own settings; Platform Admins can view/override any tenant's.

**Independent Test**: Tenant surface always resolves own `tenant_id` from guard context; Admin surface can target any tenant by ID.

- [x] T016 [US2] Create `Modules/Settings/App/Http/Requests/{Admin,Tenant}/Settings/UpdateTenantSettingRequest.php`
- [x] T017 [US2] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`'s `tenant($id)`/`updateTenant($id)` actions (any tenant, Admin-scoped) and `Modules/Settings/App/Http/Controllers/Tenant/SettingsController.php`'s `show()`/`update()` actions (own tenant only, resolved from guard context, never the request body) (depends on T011)
- [x] T018 [US2] Register routes: `GET|PUT /settings/tenants/{id}` (admin-api), `GET|PUT /settings` (tenant-api)
- [x] T019 [US2] Create `Modules/Settings/App/Providers/EventServiceProvider.php` listener on `Tenant`'s `created` event, creating a `TenantSetting` row seeded from `PlatformSetting` defaults (REQ-032-003) (depends on T011)
- [x] T020 [US2] Write a one-time console command/seeder backfilling `TenantSetting` rows for any pre-existing tenants created before this module existed
- [x] T021 [US2] Feature test: tenant admin `GET|PUT /settings` always resolves own tenant, cross-tenant ID in the body is ignored/rejected; admin surface can target any tenant; new tenant creation auto-seeds a `TenantSetting` row, in `Modules/Settings/tests/Feature/TenantSettingsControllerTest.php` (depends on T017-T019)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Vendor-Tenant Read-Only Settings

**Goal**: Vendor Admins read (never write) their commission/payout terms for the active, approved workspace.

**Independent Test**: Dual-scope enforced via the reused `specs/030-vendor-audit` middleware; non-approved workspace → 404.

- [x] T022 [US3] Create `Modules/Settings/App/Http/Controllers/Vendor/SettingsController.php`'s `tenantContext()` action, reading commission/payout data from the existing `tenant_vendors` table (via a read-only call into `Modules/Vendor`'s Repository or a shared contract — decided by whichever cross-module access pattern the reference modules use), scoped by the vendor-tenant middleware's resolved context
- [x] T023 [US3] Register the `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` on this route and register `GET /settings/tenant-context` in `Modules/Settings/routes/vendor-api.php`
- [x] T024 [US3] Feature test: approved workspace returns correct commission/payout data; non-approved/wrong `X-Tenant-ID` returns 404; no write endpoint exists for this surface, in `Modules/Settings/tests/Feature/VendorSettingsControllerTest.php` (depends on T022, T023)

**Checkpoint**: US3 complete.

---

## Phase 6: US4 — Feature Flags

**Goal**: Boolean flags evaluable per tenant with platform-wide fallback.

**Independent Test**: Tenant-specific override wins over platform default; other tenants get the platform default.

- [x] T025 [US4] Implement `FeatureFlagService::isEnabled(string $key, ?int $tenantId, $actor): bool` — checks tenant-specific row first, falls back to the `tenant_id = null` platform-wide row (depends on T011)
- [x] T026 [US4] Create `Modules/Settings/App/Http/Controllers/Admin/SettingsController.php`'s `featureFlags()`/`updateFeatureFlag($key)` actions
- [x] T027 [US4] Register `GET /settings/feature-flags`, `PUT /settings/feature-flags/{key}` (admin-api) in `Modules/Settings/routes/admin-api.php`
- [x] T028 [US4] Feature test: tenant-specific override vs. platform-default fallback behavior, in `Modules/Settings/tests/Feature/FeatureFlagServiceTest.php` (depends on T025)

**Checkpoint**: US4 complete.

---

## Phase 7: US6 — Encryption

**Goal**: Encrypted settings never leak plaintext outside Admin.

- [x] T029 [US6] Apply Laravel's `encrypted` Eloquent cast conditionally on `PlatformSetting.value` when `is_encrypted=true` (verify cast works correctly alongside the typed-value registry's other types)
- [x] T030 [US6] Ensure non-admin API Resources never expose an encrypted setting's plaintext value (mask or omit — confirmed at task time against the finalized Resource design)
- [x] T031 [US6] Feature test: encrypted setting's raw DB column is not plaintext; non-admin responses never include the plaintext value, in `Modules/Settings/tests/Feature/PlatformSettingsControllerTest.php` (depends on T029, T030)

**Checkpoint**: US6 complete.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [x] T032 [P] Run `./vendor/bin/pint` against all new `Modules/Settings` files
- [x] T033 Run `specs/032-settings/quickstart.md` scenarios 1–6 end-to-end
- [x] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `032-settings` to `issued` once GitHub issues are created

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
