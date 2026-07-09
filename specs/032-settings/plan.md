# Implementation Plan: Settings Module — Implementation Spec

**Branch**: `032-settings` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/032-settings/spec.md`

## Summary

Build `Modules/Settings` from scratch (currently 100% scaffold boilerplate): a typed configuration registry across platform (`PlatformSetting`), tenant (`TenantSetting`), and vendor-tenant (read-only, via existing `tenant_vendors`) scopes, plus boolean feature flags (`FeatureFlag`), with cache-with-invalidation reads and audited writes. Patterned on `Modules/Core`'s `CoreConfig` for the typed key/value/type mechanics and `Modules/Vendor`'s dual-scope middleware (`specs/030-vendor-audit`) for vendor-read access.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency. Uses Laravel's built-in `encrypted` cast (Eloquent) for REQ-032-008, no secrets-manager package.

**Storage**: MySQL/MariaDB. **New migrations required**: `platform_settings` (key/value/type/is_encrypted registry, unique `key`), `tenant_settings` (one row per tenant, unique `tenant_id`, FK cascade — reusing the entity already documented as existing in `Modules/Tenant`'s Key Entities per `specs/027-tenant-audit`, but the table doesn't yet exist in code, so this spec creates it fresh under `Modules/Settings`, not `Modules/Tenant`, per module-ownership convention), `feature_flags` (nullable `tenant_id`, `key`, `is_enabled`, unique `(tenant_id, key)`).

**Testing**: PHPUnit feature tests under `Modules/Settings/tests/Feature`, registered in `phpunit.xml`; includes typed-validation, cache-invalidation, tenant-scoping, vendor dual-scope read, and audit-entry assertions.

**Target Platform**: New Laravel API surfaces (admin/tenant/vendor); no user-api surface (per REQ scope — customers don't manage settings directly).

**Project Type**: Web service module (`Modules/Settings`), new build.

**Performance Goals**: Settings reads must be cache-served on the hot path (no DB hit per request once warm), per REQ-032-006.

**Constraints**: Must not touch `Modules/Core`'s existing `core_configs` table/data (Out of Scope); must reuse `specs/030-vendor-audit`'s dual-scope middleware rather than building a new one; audit mechanism uses the existing polymorphic `created_by`/`updated_by` columns, not a dependency on the not-yet-built `Modules/AuditLog`.

**Scale/Scope**: New module, 8 requirements, 3 new entities/migrations, integrates with `Modules/Tenant` (provisioning hook) and `Modules/Vendor` (dual-scope middleware reuse).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `TenantSetting` reads/writes on the Tenant surface resolve `tenant_id` from guard context, never the request body, mirroring every compliant module audited this tier; vendor-tenant reads reuse the already-compliant dual-scope middleware from `specs/030-vendor-audit`.
- **Principle II (Module-First Architecture)** — New module follows `Controller → ServiceInterface → Service → Repository → Model` throughout, matching every reference module.
- **Principle III (Convention Over Invention)** — PASS explicitly by design: all three "Open decisions" from the source doc were resolved by picking the simplest, already-available primitive (separate registry instead of migrating Core, Laravel's `encrypted` cast instead of a secrets manager, boolean flags instead of percentage rollouts) rather than inventing new infrastructure.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php` (admin `settings.*` keys), `config/tenant_acl.php` (tenant `settings.*` keys), `config/vendor_acl.php` (vendor `settings.show` read-only key) ship from day one, avoiding the ACL-completeness gaps found repeatedly earlier in this tier (`specs/030`, `specs/031`).
- **Principle V (Migration Discipline)** — All three new migrations get correct, working `down()` methods; `tenant_id`/`vendor_id`-bearing tables use `cascadeOnDelete()`.
- **Principle VI (API Surface Consistency)** — Routes follow `<surface>-api.settings.<action>` naming; response envelope via `ApiResponseTrait` from the start.
- **Principle VII (Observability and Testability)** — `Modules/Settings/tests` registered in `phpunit.xml` from the first commit, not retrofitted later.

No violations — this is a from-scratch build following every established convention in the rollout; no Complexity Tracking entries needed.

## Project Structure

### Documentation (this feature)

```text
specs/032-settings/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Settings/
├── Database/migrations/
│   ├── YYYY_MM_DD_HHMMSS_create_platform_settings_table.php
│   ├── YYYY_MM_DD_HHMMSS_create_tenant_settings_table.php
│   └── YYYY_MM_DD_HHMMSS_create_feature_flags_table.php
├── App/
│   ├── Models/{PlatformSetting,TenantSetting,FeatureFlag}.php
│   ├── Contracts/{PlatformSettingServiceInterface,TenantSettingServiceInterface,FeatureFlagServiceInterface}.php
│   ├── Services/{PlatformSettingService,TenantSettingService,FeatureFlagService}.php
│   ├── Repositories/{PlatformSettingRepository,TenantSettingRepository,FeatureFlagRepository}.php
│   ├── Filters/{PlatformSettingFilter,TenantSettingFilter}.php
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant,Vendor}/SettingsController.php
│   │   ├── Requests/{Admin,Tenant}/Settings/{Store,Update}SettingRequest.php
│   │   └── resources/{Admin,Tenant,Vendor}/Settings/{SettingsResource,BaseSettingsResource}.php
│   ├── Observers/TenantSettingProvisioningObserver.php   # listens on Tenant creation (REQ-032-003), or a Tenant-module event listener — decided in research.md
│   └── Providers/{SettingsServiceProvider,RouteServiceProvider,EventServiceProvider}.php
├── config/{config.php,acl.php,tenant_acl.php,vendor_acl.php}
├── routes/{admin-api.php,tenant-api.php,vendor-api.php}
└── tests/Feature/  # NEW — PlatformSettingsControllerTest, TenantSettingsControllerTest, VendorSettingsControllerTest, FeatureFlagServiceTest
```

**Structure Decision**: Full new module build following the exact layout of every already-audited sibling module in this rollout. `Modules/Settings/App/Http/Controllers/User/SettingsController.php` (the current scaffold stub, wrong-guard) is deleted and replaced with the three real surfaces.

## Complexity Tracking

*No Constitution Check violations — from-scratch build following established conventions throughout.*
