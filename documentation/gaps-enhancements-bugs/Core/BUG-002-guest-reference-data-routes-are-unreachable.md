# [BUG] Guest reference-data routes are unreachable

**Module:** Core
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Controllers/User/ColorController.php:20-27`
- `Modules/Core/App/Http/Controllers/User/TagController.php:20-30`
- `app/Helpers/Core.php:97-107`

**Related code:**
- `Modules/Core/config/core_config.php:316-323`
- `Modules/Core/Database/Seeders/CoreConfigSeeder.php:79-86`
- `Modules/Core/routes/user-api.php:20-40`

**Related documentation:**
- `documentation/modules/core.md:187-203`

**Related specs:**
- `specs/022-core-audit/spec.md:18-24`

## Description

Core documents storefront Color and Tag reads as public. Color nevertheless always installs `auth:user-api`. Tag tries to respect guest mode, but the helper queries `mobile_app_guest_mode` while the registry and seeder define `mobile_app_client_guest_mode`. The helper therefore returns false and installs authentication even in a freshly seeded environment where guest mode is enabled.

## Evidence

- User Color unconditionally applies auth middleware.
- User Tag omits auth only when `core()->isGuestModeAllowed()` is truthy.
- The helper's queried key does not exist anywhere else in the repository.
- The real key is seeded to `1`.
- Module documentation labels config/tag/color reads as public storefront routes.

## Expected behavior

When storefront guest access is enabled, guests can retrieve the shared colors and active tags needed to render catalog UI; the behavior is consistent across both endpoints.

## Actual behavior

Guests receive 401 from Color always and from Tag even when the configured guest-mode flag is enabled.

## Why it matters

Guest catalog pages cannot rely on the documented reference APIs, and a seeded configuration value appears enabled while having no effect.

## Root cause

Color retained an unconditional guard and Tag uses a stale config-key name rather than one typed/shared key definition.

## Reproduction / Failure scenario

1. Seed Core config (`mobile_app_client_guest_mode=1`).
2. Call `/api/user/v1/colors` without a JWT; receive 401.
3. Call `/api/user/v1/tags` without a JWT; the helper finds no row under the stale key and receive 401.

## Suggested direction

Define the guest-mode key once and use it through a typed config accessor. Apply one explicit storefront policy to both Color and Tag, or make both always public if the documentation remains authoritative.

## Tests required

- Guest-mode enabled permits unauthenticated Color and Tag reads.
- Guest-mode disabled behavior is explicit and consistent.
- Authenticated customer access remains unchanged.
- The seeded key and runtime accessor cannot drift.

## Affected modules

- Storefront/Product clients that render colors or tag filters.

## Dependencies / Related findings

- `AUTH-001-core-utility-routes-bypass-required-rbac.md`

## Recommendation

Repair before treating the user reference endpoints as part of the guest storefront contract.

## Acceptance criteria

- Color and Tag follow the same documented guest policy.
- The runtime helper reads the registered/seeded key.
- Guest-mode on/off behavior has endpoint tests.

## Resolution

Fixed on 2026-08-14. `core()->isGuestModeAllowed()` now reads the seeded
`mobile_app_client_guest_mode` key, and user Color/Tag both use that same
guest-mode policy.
