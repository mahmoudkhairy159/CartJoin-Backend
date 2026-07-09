# Quickstart: Verifying the Brand Module Audit

## Scenario 1: Vendor dual-scoping now functional

1. As a Vendor Admin approved for Tenant A, call `GET /api/vendor/v1/brands` with `X-Tenant-ID: A` — expect Tenant A's active brands, not an empty list.
2. Same vendor, `X-Tenant-ID` = a non-approved or nonexistent tenant — expect 404.
3. Same vendor, no `X-Tenant-ID` header — expect 404.
4. `GET /api/vendor/v1/brands/{id}` for a real Tenant A brand with `X-Tenant-ID: A` — expect success (not the always-404 behavior from before the fix).

## Scenario 2: Slug uniqueness

1. As a Tenant Admin, create a brand with `en.name` producing slug `acme`.
2. Attempt to create a second brand in the same tenant with a name producing the same slug — expect 422.
3. Create a brand with the same slug in a *different* tenant — expect success.

## Scenario 3: Resource consolidation

1. Confirm Admin/Tenant/Vendor/User `BrandResource` responses are byte-identical to pre-refactor output for existing fields.

## Scenario 4: Error handling

1. Simulate an internal error in `Vendor\BrandController::show()` (e.g. a forced exception) — confirm it surfaces as a 500/logged error, not silently as a 404.

## Scenario 5: No regression

1. Run `Modules/Brand/tests/Feature` (`php artisan test Modules/Brand`) — all cases pass.
2. Manually exercise Admin/Tenant/User Brand CRUD, dropdown, export, and toggle-active — confirm identical behavior to pre-audit.
