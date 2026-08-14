# [AUTH] TenantAdmin show actions require update permission

**Module:** TenantAdmin
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Http/Controllers/Admin/TenantAdminController.php:35-38`
- `Modules/TenantAdmin/App/Http/Controllers/Admin/TenantRoleController.php:31-34`
- `Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantAdminController.php:40-43`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php`
- `Modules/TenantAdmin/App/Http/Middleware/CheckPermission.php`
- `Modules/TenantAdmin/config/acl.php`
- `Modules/TenantAdmin/config/tenant_acl.php`

**Related documentation:**
- `documentation/business-requirements/platform-admin.md`
- `documentation/business-requirements/tenant-admin.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — did not identify these middleware overlaps

## Description

Three detail actions are listed in both show and update middleware declarations. Because both custom permission middleware instances must pass, a read-only Platform Admin cannot view a tenant admin or tenant role, and a read-only Tenant Admin cannot view a staff record, unless each is also granted mutation authority.

## Evidence

- Admin TenantAdmin `show` appears in both `tenant-admins.show` and `tenant-admins.update` `only()` arrays.
- Admin TenantRole `show` appears in both `tenant-roles.show` and `tenant-roles.update` arrays.
- Tenant TenantAdmin `show` appears in both tenant-admin show and update arrays.
- ACL files define show and update as separate permission keys.
- Permission middleware rejects on every missing requested key.

## Expected behavior

Authenticated actors with the relevant `.show` grant can use list/detail endpoints without receiving `.update`.

## Actual behavior

Detail reads are AND-gated by show and update permissions.

## Why it matters

Least-privilege support and audit roles either receive unexpected 403 responses or must be over-privileged with staff/role mutation access.

## Root cause

`show` was included in update middleware `only()` lists while configuring controllers.

## Reproduction / Failure scenario

1. Give a Platform Admin `tenant-admins.show` but not `tenant-admins.update`.
2. Request `GET /api/admin/v1/tenant-admins/{id}`.
3. Show middleware passes; update middleware rejects with 403.
4. Repeat for Admin role detail and Tenant staff detail.

## Suggested direction

Remove `show` from update middleware declarations and add show-only authorization boundary tests.

## Tests required

- Show-only Admin can view staff and roles but cannot update either.
- Show-only Tenant Admin can view own-tenant staff but cannot update it.
- Missing show permission still returns 403.
- Cross-tenant detail remains 404 on the tenant surface.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before release to preserve least-privilege RBAC.

## Acceptance criteria

- Detail endpoints require authentication plus only their show key.
- Mutation endpoints continue to require update.
- Feature tests cover show-only roles on all three affected paths.

