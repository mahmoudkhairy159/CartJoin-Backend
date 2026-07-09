# Quickstart: Verifying the Pricing Module Audit

## Scenario 1: Vendor dual-scoping now correct

1. As a Vendor Admin approved for Tenant A, request a price quote/list with `X-Tenant-ID: A` — expect correct Tenant A pricing data, not a null-tenant result.
2. Same vendor, non-approved/missing `X-Tenant-ID` — expect 404.

## Scenario 2: Layering compliance

1. Grep `Modules/Pricing/App/Services/Stages` for `use Modules\Coupon`, `use Modules\Promotion`, `use Modules\PriceList` — expect zero direct model imports.
2. Run the full pipeline test with a coupon + promotion + flash sale all applicable to one product — confirm the computed quote is identical to pre-refactor behavior.

## Scenario 3: Filter fix

1. List product prices with `active=1` — expect only active records.
2. List with `active=0` — expect only inactive records.

## Scenario 4: Documentation and enum

1. Confirm `documentation/dependency-map.md`'s diagram and table both list the same Pricing dependencies, matching a fresh grep of real imports.
2. Confirm `ProductPriceType` responds to `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`.

## Scenario 5: No regression

1. Run `Modules/Pricing/tests` (`php artisan test Modules/Pricing`) — all cases pass, including the extended full-pipeline test.
2. Manually exercise a tenant-admin price-quote request with no coupon/promotion active — confirm identical output to pre-audit.
