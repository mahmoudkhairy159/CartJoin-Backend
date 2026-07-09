# Quickstart: Verifying the Vendor Module Audit

## Scenario 1: Dual-scoping enforcement

1. As a Vendor Admin approved for Tenant A, call any `vendor-api` endpoint with `X-Tenant-ID` = Tenant A — expect success.
2. Same vendor, `X-Tenant-ID` = Tenant B (a `pending`/`suspended`/`rejected` or nonexistent relationship) — expect 404.
3. Same vendor, no `X-Tenant-ID` header at all — expect 404 (or a clear validation rejection, per the finalized middleware behavior).

## Scenario 2: Cross-tenant data isolation on sub-resources

1. As a Vendor Admin with payout accounts under both Tenant A and Tenant B (approved for both), set `X-Tenant-ID` = Tenant A — confirm only Tenant A's payout accounts/addresses/documents are visible, not Tenant B's.

## Scenario 3: ACL registry completeness

1. Confirm `tenant-vendors.*`, vendor-portal `vendor-documents.*`/`vendor-payout-accounts.*` keys all appear in `Modules/Vendor/config/{tenant_acl,vendor_acl}.php`.
2. Confirm a tenant/vendor role can be granted these permissions through the standard role-editor flow.

## Scenario 4: Schema and performance

1. Confirm `vendors` table has no `name` column after migrating.
2. List tenant-vendors or vendor-payout-accounts with query logging enabled — confirm no additional per-record query for `vendor.name`.

## Scenario 5: No regression

1. Run `Modules/Vendor/tests/Feature` (`php artisan test Modules/Vendor`) — all cases pass.
2. Manually exercise Admin/Tenant Vendor CRUD and TenantVendor state-machine transitions — confirm identical behavior to pre-audit.
