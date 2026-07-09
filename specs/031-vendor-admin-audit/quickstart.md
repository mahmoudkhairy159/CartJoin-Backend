# Quickstart: Verifying the VendorAdmin Module Audit

## Scenario 1: Dual-scoping and role isolation

1. As Vendor A admin, list roles — expect only Vendor A's roles.
2. As Vendor A admin, attempt `GET /vendor-roles/{vendor-B-role-id}` — expect 404.
3. Vendor-portal request with a missing/invalid/non-approved `X-Tenant-ID` — expect 404.

## Scenario 2: Backfill correctness

1. Before migrating: note every `VendorAdmin.role_id` and which vendor it belongs to.
2. After migrating: confirm every `VendorAdmin.role_id` still resolves to a role with identical `permission_type`/`permissions`, now owned by that admin's own vendor.

## Scenario 3: Delete/restore consistency

1. Delete a staff account via the Admin surface — confirm the row still exists with `deleted_by_user_at` set (not hard-deleted).
2. Restore that account — confirm `deleted_by_user_at` is cleared and `is_active` is `1`.

## Scenario 4: Permission and no regression

1. As a Vendor Admin lacking a permission, call a guarded endpoint — expect HTTP 403 with body `statusCode: 403`.
2. Run `Modules/VendorAdmin/tests/Feature` (`php artisan test Modules/VendorAdmin`) — all cases pass.
3. Manually exercise VendorAdmin CRUD, profile, address, import/export — confirm identical behavior to pre-audit.
