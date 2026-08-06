# Quickstart Validation: Core Vendor Surface Hardening

## Preconditions

- A vendor admin JWT.
- A tenant ID linked to the authenticated vendor by an approved `tenant_vendors` row.
- Required vendor ACL grants.

## Scenarios

1. Call each Core vendor endpoint with the JWT, approved `X-Tenant-ID`, and permission; expect the pre-existing success payload.
2. Repeat without `X-Tenant-ID`; expect 404.
3. Repeat with a non-numeric or non-positive header; expect 404.
4. Repeat with a tenant having no relationship or a pending/suspended/rejected relationship; expect the same 404 body.
5. Use an approved workspace but remove the route permission; expect the existing vendor RBAC denial response.
6. Call without authentication; expect 401.
7. Inspect `/configs`; verify only storefront-safe values appear.
8. Compare admin, tenant, and user Core route definitions before/after; expect no changes.

## Suggested verification commands

Do not run the PHPUnit command until the repository owner confirms test execution.

```bash
./vendor/bin/pint --test Modules/Core/App/Providers/RouteServiceProvider.php Modules/Core/App/Http/Controllers/Vendor Modules/Core/App/resources/Vendor Modules/Core/routes/vendor-api.php Modules/Core/config/vendor_acl.php Modules/Core/tests
php artisan test Modules/Core/tests/Feature/VendorColorReadTest.php
php artisan test Modules/Core/tests/Feature/VendorTagAndConfigReadTest.php
php artisan test Modules/Core/tests/Feature/VendorPresignedUploadTest.php
```
