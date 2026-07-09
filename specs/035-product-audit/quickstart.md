# Quickstart: Verifying the Product Module Audit

## Scenario 1: Vendor dual-scoping now functional

1. As a Vendor Admin approved for Tenant A, call Vendor Product endpoints with `X-Tenant-ID: A` — expect real product data, not an empty/broken response.
2. Same vendor, non-approved/missing `X-Tenant-ID` — expect 404.

## Scenario 2: Variant/image ownership IDOR closed

1. As a Tenant Admin owning Product P1 (Tenant A) and Product P2 (Tenant B, hypothetically another admin's), attempt `PUT .../products/{P1.id}/variants/{variant-belonging-to-P2}` — expect 404, not a successful update.
2. Attempt the equivalent for `DELETE .../products/{P1.id}/images/{image-belonging-to-P2}` — expect 404.
3. A legitimate update/delete of a variant/image that genuinely belongs to the claimed product still succeeds.

## Scenario 3: Storefront guest access

1. As an unauthenticated guest, call `GET /api/user/v1/product/products` against a known tenant's domain/subdomain — expect published products for that tenant, not a 401.
2. As an authenticated customer, call the same endpoint — expect identical results to before the fix.

## Scenario 4: Enum and cleanup fixes

1. Confirm all four Product enums respond to `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`.
2. Confirm `vendor.products.submit` either gates a real action or no longer exists in `vendor_acl.php`.
3. Confirm attribute-value list endpoints return via `AttributeValueCollection`.

## Scenario 5: No regression

1. Run `Modules/Product/tests/Feature` (`php artisan test Modules/Product`) — all cases pass.
2. Manually exercise Admin/Tenant Product CRUD and variant generation — confirm identical behavior to pre-audit.
