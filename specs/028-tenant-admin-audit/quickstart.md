# Quickstart: Verifying the TenantAdmin Module Audit

## Scenario 1: Tenant role isolation

1. As Tenant A admin, list roles — expect only Tenant A's roles.
2. As Tenant A admin, attempt `GET /tenant-roles/{tenant-B-role-id}` — expect 404.
3. As Tenant A admin, create a new TenantAdmin with Tenant B's `role_id` — expect a validation error (422).

## Scenario 2: Backfill migration correctness

1. Before migrating: note every `TenantAdmin.role_id` and which tenant it belongs to.
2. After migrating: confirm every `TenantAdmin.role_id` still resolves to a role with identical `permission_type`/`permissions`, now owned by that admin's own tenant.
3. Confirm no tenant lost access to a role/permission set it had before the migration.

## Scenario 3: Bulk import safety

1. As Tenant A admin, import a CSV row whose email matches an existing Tenant B admin's email.
2. Expect a new TenantAdmin record created under Tenant A — confirm Tenant B's original admin record (role_id, is_active, blocked, password) is completely unchanged.

## Scenario 4: Uniqueness validation correctness

1. As Tenant A admin, create a new TenantAdmin whose email matches an existing Tenant B admin's email — expect success (different tenants, allowed).
2. As Tenant A admin, create a new TenantAdmin whose email matches an existing Tenant A admin's email — expect a validation error (same tenant, rejected).

## Scenario 5: Migration and permission fixes

1. Roll back the OTP migration — confirm `tenant_admin_o_t_ps` is dropped and `admin_o_t_ps` (Admin module's table) is untouched.
2. As a Tenant Admin lacking a permission, call a guarded endpoint — expect HTTP 403 with body `statusCode: 403`.

## Scenario 6: No regression

1. Run `Modules/TenantAdmin/tests/Feature` (`php artisan test Modules/TenantAdmin`) — all cases pass.
2. Manually exercise TenantAdmin CRUD, profile, address, FCM-token, deactivate/restore — confirm identical behavior to pre-audit.
