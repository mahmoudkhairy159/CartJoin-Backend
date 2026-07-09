# Quickstart: Verifying the Area Module Audit

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later.

## Scenario 1: Cities migration rollback works

1. On a test database with the module migrated, run `php artisan migrate:rollback --step=1` targeting the Cities migration (or a full `migrate:fresh` cycle that exercises `down()`).
2. Expect no exception; the `cities` table and its FKs/indexes are fully removed; the `countries` table is untouched.

## Scenario 2: Countries export permission actually gates

1. As a Platform Admin **without** `countries.export` granted, call the countries export endpoint — expect 403 in the standard `errorResponse` shape.
2. Grant `countries.export`, repeat — expect 200 with the exported file, unchanged from the existing `states.export`/`cities.export` behavior shape.

## Scenario 3: New ACL files don't change existing behavior

1. As Tenant Admin, call every existing Tenant Area read endpoint (`index`, `show`, `getByCountryId`, `getByStateId`) — expect identical responses to pre-audit behavior (no new 403s appear).
2. As Vendor Admin, repeat for Vendor Area read endpoints — same expectation.
3. Confirm `Modules/Area/config/tenant_acl.php` and `config/vendor_acl.php` exist and are loaded via `AreaServiceProvider::registerConfig()` (e.g. `config('tenant_acl.countries')` resolves without error, even if empty or read-only).

## Scenario 4: No regression on Country/State/City CRUD

1. Run existing (or newly added, per Principle VII) feature tests for Country/State/City CRUD, filtering, caching, and export on all four surfaces — all must pass unchanged.

## Scenario 5 (optional, if REQ-023-005 implemented): Repository interfaces resolve

1. Call `app(CountryRepositoryInterface::class)` (and State/City equivalents) — expect the concrete repository to resolve without error, with identical runtime behavior to direct class injection.
