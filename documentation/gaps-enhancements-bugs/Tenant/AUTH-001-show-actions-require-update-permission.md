# [AUTH] Tenant and branch show actions require update permission

**Module:** Tenant
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Http/Controllers/Admin/TenantController.php:45-47`
- `Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php:42-44`
- `Modules/Tenant/App/Http/Controllers/Tenant/TenantBranchController.php:35-37`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php:18-30`
- `Modules/TenantAdmin/App/Http/Middleware/CheckPermission.php:17-31`
- `Modules/Tenant/config/acl.php`
- `Modules/Tenant/config/tenant_acl.php`

**Related documentation:**
- `documentation/modules/tenant.md`
- `documentation/business-requirements/platform-admin.md`
- `documentation/business-requirements/tenant-admin.md`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — did not identify these overlaps

## Description

Three `show()` actions are included in both a show-permission middleware declaration and an update-permission declaration. Laravel executes both middleware instances, and the custom middleware denies if any required key is absent. Read-only staff therefore cannot view tenant or branch details unless they also hold write access.

## Evidence

- Admin Tenant `show` appears in `tenants.show` and `tenants.update` `only()` lists.
- Admin Branch `show` appears in `tenant-branches.show` and `tenant-branches.update` lists.
- Tenant Branch `show` appears in `my-tenant-management.show` and `my-tenant-management.update` lists.
- ACL files define show and update as separate grants.
- Both permission middleware implementations loop through every requested permission and return 403 on a missing one.
- Tests cover no-permission and all-permission actors, but no show-only actor.

## Expected behavior

A caller with the relevant `.show` permission can execute read-only index/detail actions. `.update` is required only for mutating actions.

## Actual behavior

`show()` is AND-gated by show and update permissions on all three controller paths.

## Why it matters

Least-privilege support, audit, and operations roles cannot inspect records without receiving mutation authority, leading either to unexpected 403 responses or over-privileged role grants.

## Root cause

`show` was accidentally copied into each update middleware's `only()` list.

## Reproduction / Failure scenario

1. Create an Admin role with `tenants.show` but not `tenants.update`.
2. Call `GET /api/admin/v1/tenants/{id}`.
3. The show middleware passes, then update middleware rejects the request with 403.
4. Equivalent failures occur for Admin and Tenant branch detail routes.

## Suggested direction

Remove `show` from update middleware declarations and add explicit show-only boundary tests for each affected surface.

## Tests required

- Show-only Admin can view Tenant detail but cannot update it.
- Show-only Admin can view Branch detail but cannot update it.
- Show-only Tenant Admin can view own Branch detail but cannot update it.
- Update-only behavior is explicitly defined without accidentally granting read routes.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — correct RBAC boundaries are required for least-privilege roles.

## Acceptance criteria

- Each show action requires only its show permission plus authentication.
- Each update action still requires update permission.
- Show-only and update-denied feature tests cover all three paths.

## Resolution

Removed `show` from the `.update` middleware `only()` list on all three
affected controllers — `Modules/Tenant/App/Http/Controllers/Admin/TenantController.php`,
`Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php`, and
`Modules/Tenant/App/Http/Controllers/Tenant/TenantBranchController.php`.
`show` now requires only its own `.show` permission, matching every other
action's single-permission gate. New show-only-vs-update-denied feature
tests were not added in this pass — flagged as a follow-up.

