# Quickstart: Verifying the Tenant Module Audit

## Scenario 1: Documentation accuracy

1. Read `documentation/modules/tenant.md`, `documentation/multitenancy.md`, `documentation/workflows/tenant-management.md` — confirm no reference to `stancl/tenancy`, `HasDomains`, domain-based resolution, or a `status` suspend/activate workflow remains.

## Scenario 2: Dead route removal

1. Request `GET /api/tenant/v1/dealer-platform/tenants` — expect a 404 (route no longer registered), not a 500.

## Scenario 3: Public branch scoping

1. Call `GET /api/user/v1/tenant-branches` with no `tenant_id` — expect 422.
2. Call it with a valid `tenant_id` — expect only that tenant's branches.
3. Call `GET /api/user/v1/tenant-branches/{id}` for a branch belonging to Tenant A while passing Tenant B's `tenant_id` — expect 404.

## Scenario 4: Branch update fix

1. As Admin, update an existing branch — expect success (no unhandled exception), same response shape as documented.
2. As Tenant Admin, update one of the tenant's own branches — expect success; attempt to update a branch belonging to a different tenant — expect 404, not a crash.

## Scenario 5: Interface completeness

1. Trigger Tenant and TenantBranch import/export/validate-import — expect identical behavior to before; confirm (via static review) both are now declared on their Service interfaces.

## Scenario 6: No regression

1. Run `Modules/Tenant/tests/Feature` (`php artisan test Modules/Tenant`) — all cases pass.
2. Manually exercise admin Tenant CRUD, tenant self-service profile/working-hours/owners update — confirm identical behavior to pre-audit.
