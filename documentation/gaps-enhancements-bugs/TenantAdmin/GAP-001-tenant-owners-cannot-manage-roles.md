# [GAP] Tenant owners cannot create or manage their own roles

**Module:** TenantAdmin
**Category:** gap
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/routes/tenant-api.php:8-14`
- `Modules/TenantAdmin/config/tenant_acl.php:4-17`
- `Modules/TenantAdmin/routes/admin-api.php:32-39`

**Related code:**
- `Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantRoleController.php`
- `Modules/TenantAdmin/App/Http/Controllers/Admin/TenantRoleController.php`
- `Modules/TenantAdmin/App/Services/TenantRoleService.php`

**Related documentation:**
- `documentation/business-requirements/tenant-owner.md:58-67`
- `documentation/business-requirements/tenant-owner.md:109`
- `documentation/business-requirements/tenant-admin.md:96-100`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — limited its tenant role acceptance criteria to read isolation

## Description

Tenant roles are tenant-owned records, and the Tenant Owner workflow explicitly starts with creating a role and assigning its permissions. The tenant API nevertheless exposes only index/dropdown/all/show. Its ACL contains only role-show keys; create, update, and destroy remain exclusive to Platform Admin.

## Evidence

- The tenant route group defines four GET role endpoints and no role mutation.
- Tenant ACL exposes `roles.show` and `tenant-roles.show` only.
- Admin routes and ACL provide create/update/destroy, proving the service already supports the operations.
- The Tenant Owner BRS says owners manage roles/permissions for their own tenant and create roles during staff delegation.
- The Tenant Admin BRS says staff cannot grant permissions they do not hold, implying a tenant-scoped permission-ceiling rule that is also absent.

## Expected behavior

Tenant owners, and delegated staff with appropriate constrained grants, can create/update/delete roles inside their tenant. They cannot grant permissions outside the actor's allowed ceiling, and cross-tenant IDs remain 404/422 as appropriate.

## Actual behavior

Tenant actors can browse roles but cannot create or maintain them; every role change requires a Platform Admin.

## Why it matters

The primary staff-delegation workflow is operationally blocked and the platform becomes a bottleneck for routine tenant RBAC changes.

## Root cause

Spec 028 hardened tenant role reads and Platform Admin writes but never added the tenant-owned role-management surface described by the actor requirements.

## Reproduction / Failure scenario

1. Authenticate a Tenant Owner who needs a warehouse or support role.
2. Inspect/call `/api/tenant/v1/tenant-roles` routes.
3. Only read endpoints exist; POST/PUT/DELETE have no route or tenant ACL key.
4. The owner must ask a Platform Admin to alter tenant-owned RBAC data.

## Suggested direction

Add tenant-scoped role CRUD through the existing service with context-derived `tenant_id`, ownership-scoped repository mutations, role-in-use deletion rules, and a permission ceiling preventing delegation beyond the actor/platform policy.

## Tests required

- Owner can create/update a role in their tenant.
- Foreign role IDs return 404 and body tenant IDs are ignored/rejected.
- Non-owner staff need explicit role-management grants.
- An actor cannot grant a permission outside its ceiling.
- Deleting an assigned role follows an explicit safe rule.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-platform-admin-can-assign-a-foreign-tenant-role.md)

## Recommendation

Implement before tenant self-service release because staff delegation is a core owner workflow, not an optional enhancement.

## Acceptance criteria

- Tenant role CRUD exists with separate show/create/update/destroy ACL keys.
- All writes derive tenant ownership from canonical context.
- Permission grants are constrained by documented platform and actor ceilings.
- Assigned-role deletion behavior is explicit and tested.

## Review status update

Fixed on 2026-08-14. Added tenant-scoped role CRUD end to end:
- `Modules/TenantAdmin/routes/tenant-api.php` now exposes `POST/PUT/DELETE /tenant-roles`, alongside the existing read endpoints.
- `Modules/TenantAdmin/config/tenant_acl.php` adds separate `tenant-roles.create`/`.update`/`.destroy` keys, gated by `tenantPermission` middleware in `Http/Controllers/Tenant/TenantRoleController.php`.
- New `Http/Requests/Tenant/TenantRole/{Store,Update}TenantRoleRequest` never accept `tenant_id` from the body — `TenantRole::creating()` (`BelongsToCurrentTenant`) stamps it from the resolved context — and validate `permissions` against the tenant ACL catalog via the new `Rules/ValidTenantPermissionKeysRule` (backed by `TenantPermissionRepository::getValidPermissionKeys()`).
- `TenantRoleService::updateOne()`/`deleteOne()` take an optional `$tenantId` and call `requireTenantOwnership()` (404, not 403, on a foreign-tenant id — mirrors `TenantAdminService`'s REQ-028-007 pattern); the Admin surface keeps passing `null` (cross-tenant by design).
- `TenantRoleService::createOne()`/`updateOne()` take an optional `$actingAdmin`; when present, the new `TenantRolePrivilegePolicy` enforces the grant-ceiling rule (a tenant admin cannot grant `permission_type = all` or any permission key it does not itself hold), throwing `Exceptions\TenantRolePrivilegeDeniedException` (mapped to 403).
- `TenantRoleService::deleteOne()` now blocks deletion of a role still assigned to tenant admins via the new `Exceptions\TenantRoleInUseException` (mapped to 400), mirroring the Admin module's `RoleInUseException` guard.
- Added the corresponding `tenant.tenant-roles.*` ACL labels and CRUD/error message strings to `lang/en/app.php` and `lang/ar/app.php`.

The Admin (Platform) surface is unaffected — `TenantRoleService`'s new parameters all default to `null`/skip, preserving cross-tenant Platform Admin behavior.

