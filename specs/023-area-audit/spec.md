# Area Module — Compliance Audit

> **Status**: Draft
> **Phase**: Cross-cutting (Marketplace Foundation, per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 023

## Overview

`Area` is the platform's shared geography reference module: Countries, States, and Cities, consumed by User/Vendor addresses, Tenant branches, and Shipping zones. It has no dependency on other business modules and sits at the base of the dependency graph alongside Core. This spec is a **compliance audit** — Area's Controller→Service→Repository layering, Form Requests, Resources, filters, and exports are already correct and well-built. The audit found one confirmed data-integrity bug and two real gaps against `.specify/memory/constitution.md`. **Zero behavior regression** for everything already correct; most of the module stays untouched.

## Clarifications

### Session 2026-07-07

- Q: The Cities migration's `down()` incorrectly runs `Schema::table('countries', ...)` to drop FKs/indexes that actually belong to `cities`, then separately drops the `cities` table — confirmed by direct read of the migration file (lines 33–43). Since `countries` has no `country_id`/`state_id` columns, this `down()` throws on rollback today. Should the fix touch the migration file directly, or ship a new corrective migration? → A: Fix the existing migration file directly. This is a `down()`-only bug (the `up()` schema is correct and already deployed); no `up()` schema changed, so no new migration is needed — correcting `down()` in place is safe and matches "migrations MUST have a matching down() that reverses it" (Constitution Principle V), which today's file fails to do correctly.
- Q: Area ships `config/acl.php` but no `config/tenant_acl.php` or `config/vendor_acl.php`, despite having live Tenant and Vendor guarded surfaces (Constitution Principle IV requires both unconditionally). Should this audit add empty-but-present config files (since Tenant/Vendor surfaces are currently read-only with no permission-gated actions), or add real permission keys and start gating Tenant/Vendor endpoints? → A: Add the config files now (even if their permission arrays start empty or list only read `.show` keys for future use), to satisfy the constitutional requirement structurally, without changing current Tenant/Vendor route behavior (no new middleware added to existing read-only routes in this audit — that would be a behavior change out of scope). This resolves the compliance gap without touching working endpoints.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `admin-api` | Manage countries, states, cities; export lists |
| Tenant Admin | `tenant-api` | Read geography data for branch/shipping setup |
| Vendor Admin | `vendor-api` | Read geography data for vendor address setup |
| Customer | `user-api` (public, no auth) | Read geography data for checkout address forms |

## User Stories

- As a **maintainer**, I want **the Cities migration's `down()` to actually reverse the Cities table**, so that `php artisan migrate:rollback` doesn't throw and doesn't leave the schema in an inconsistent state.
- As a **maintainer**, I want **`config/tenant_acl.php` and `config/vendor_acl.php` present in Area**, so that the module structurally satisfies the same ACL-file contract every other tenant/vendor-facing module satisfies, ready for future permission-gated actions.
- As a **Platform Admin**, I want **the `countries.export` permission registered**, so that the existing `exportCountries()` guard (`permission:countries.export`) actually resolves instead of permanently denying every admin.

## Functional Requirements

### Migration Correctness

**REQ-023-001**: The Cities table migration's `down()` method must reverse the Cities table (`Schema::table('cities', ...)` then `Schema::dropIfExists('cities')`), not the Countries table.
- Acceptance: Running `php artisan migrate:rollback` for this migration succeeds without error and leaves no orphaned `cities` schema artifacts; the `countries` table is untouched by this migration's `down()`.

### ACL Structural Compliance

**REQ-023-002**: Area must ship `config/tenant_acl.php`, structurally matching the format used by `config/acl.php`, even if it currently contains no gated write actions (Tenant surface is read-only today).
- Acceptance: `Modules/Area/config/tenant_acl.php` exists and is merged into `config('tenant_acl')` by `AreaServiceProvider::registerConfig()`, matching the pattern in `config/acl.php`.

**REQ-023-003**: Area must ship `config/vendor_acl.php`, matching the format used by `config/acl.php`, even if it currently contains no gated write actions (Vendor surface is read-only today).
- Acceptance: `Modules/Area/config/vendor_acl.php` exists and is merged into `config('vendor_acl')` by `AreaServiceProvider::registerConfig()`.

**REQ-023-004**: The existing `countries.export` permission gap must be closed — the `admin/countries/export` route already carries a `permission:countries.export` middleware, but the key is absent from `config/acl.php`, meaning it currently denies every admin unconditionally.
- Acceptance: `config/acl.php` registers a `countries.export` key under the `countries` permission group, consistent with the existing `states.export` / `cities.export` entries; a Platform Admin granted this permission can successfully call the countries export endpoint.

### Repository Interface Consistency (optional hardening)

**REQ-023-005**: `CountryRepository`, `StateRepository`, `CityRepository` should be bound behind repository interfaces (`CountryRepositoryInterface`, etc.) in `AreaServiceProvider`, matching the dependency-inversion depth used elsewhere, so services depend on an interface rather than a concrete repository class.
- Acceptance: `AreaServiceProvider::register()` binds all three repository interfaces; `CountryService`/`StateService`/`CityService` constructors type-hint the interface, not the concrete repository.

## Success Criteria

- `php artisan migrate:rollback` on the Cities migration completes without error.
- Area ships all three ACL config files (`acl.php`, `tenant_acl.php`, `vendor_acl.php`), matching every other tenant/vendor-facing module.
- A Platform Admin with the `countries.export` permission can export the countries list; one without it gets a 403 in the standard envelope — today it 403s unconditionally regardless of grant.
- No behavior change to any already-working Country/State/City CRUD, filtering, caching, or export endpoint.

## Tenant Isolation Rules

- Country/State/City are intentionally **platform-wide, not tenant-scoped** — correct as-is, confirmed by migrations (no `tenant_id` column) and must not change.
- Tenant/Vendor surfaces read this shared reference data; no tenant-owned Area records exist to isolate.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Country | Platform-wide country reference (code, phone code, coordinates) | No |
| State | Belongs to Country; platform-wide | No |
| City | Belongs to State + Country; platform-wide | No |

## Edge Cases

- What happens if `php artisan migrate:rollback` is run today, before REQ-023-001 ships? → It throws (attempting to drop FKs/indexes on `countries` that don't exist there), leaving the migration in a partially-rolled-back state. This is the confirmed bug being fixed.
- What happens to existing Tenant/Vendor read requests once `tenant_acl.php`/`vendor_acl.php` are added? → No change — these files add no new middleware to existing routes in this audit (see Clarifications); they only satisfy the structural requirement for future use.

## Assumptions

- No new database migrations beyond correcting the existing Cities migration's `down()` — the `up()` schema is correct and already deployed, so no destructive change is introduced.
- REQ-023-005 (repository interfaces) is lower priority than the other three requirements since it's an internal DI-depth improvement, not a bug or a constitutional violation of a NON-NEGOTIABLE principle — it's included because Principle II's Service→Repository layering is cleaner with it, but it can be deprioritized relative to REQ-023-001/002/003/004 if time is constrained.

## Dependencies

- **Requires**: None — Area has no upstream module dependencies (confirmed: base of the dependency graph alongside Core).
- **Enables**: Shipping (zone-to-Area linkage), User/Vendor address forms, Tenant branch setup — all consume Area's Country/State/City data, so Area's ACL/migration correctness should be settled before those modules' own audits assume Area is fully compliant.

## Out of Scope

- No new Area features, entities, or endpoints.
- No change to Country/State/City CRUD business logic, caching strategy, translations, or export logic — all already compliant.
- No new permission-gated actions added to Tenant/Vendor surfaces (they remain read-only in this audit; REQ-023-002/003 only add the structural config files).
- The soft (non-FK) reference from `countries.created_by`/`updated_by` to Admin is a documented, intentional module-boot-order tradeoff (per `documentation/modules/area.md`) — not changed here.
