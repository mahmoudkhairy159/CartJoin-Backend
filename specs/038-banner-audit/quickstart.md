# Quickstart: Verifying the Banner Module Audit

## Scenario 1: Dead vendor code path removed

1. Grep `Modules/Banner` for `vendor-api` and `VendorAdmin` — confirm no remaining reference reads a `tenant_id` attribute off a vendor-guard user.
2. Confirm `Modules/Banner/routes/vendor-api.php` remains registered (no route errors) but is still an empty stub.

## Scenario 2: Admin exception documented

1. Read `documentation/modules/banner.md` and the relevant `BannerService`/Request code comment — confirm the body-sourced `tenant_id` exception is explicitly explained.

## Scenario 3: Documentation accuracy

1. Confirm `documentation/modules/banner.md` status line no longer says "Scaffolded."
2. Confirm the placement table matches the real 6-value `BannerPlacement` enum.
3. Confirm click-tracking is listed as a future-phase item, not an MVP acceptance criterion.

## Scenario 4: Enum contract

1. Call `BannerPlacement::getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`, `label()` — confirm all exist and behave consistently with other modules' enums.

## Scenario 5: No regression

1. Run `Modules/Banner/tests/Feature` (`php artisan test Modules/Banner`) — all cases pass.
2. Manually exercise Admin/Tenant CRUD and User storefront display across placements and scheduling windows — confirm identical behavior to pre-audit.
