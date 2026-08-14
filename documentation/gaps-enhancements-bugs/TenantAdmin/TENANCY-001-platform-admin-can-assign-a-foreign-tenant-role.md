# [TENANCY] Platform Admin can assign another tenant's role to a staff account

**Module:** TenantAdmin
**Category:** tenancy
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/StoreTenantAdminRequest.php:14-25`
- `Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/UpdateTenantAdminRequest.php:16-27`
- `Modules/TenantAdmin/App/Services/TenantAdminService.php:117-153`

**Related code:**
- `Modules/TenantAdmin/App/Models/TenantAdmin.php:112-119`
- `Modules/TenantAdmin/App/Models/TenantAdmin.php:165-188`
- `Modules/TenantAdmin/Database/migrations/2026_07_28_000000_add_tenant_id_to_tenant_roles_table.php`
- `Modules/TenantAdmin/Database/migrations/2026_06_27_000000_create_tenant_admin_addresses_table.php`

**Related documentation:**
- `documentation/modules/tenant.md`
- `documentation/business-requirements/tenant-owner.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — requires role assignment to match the acting/owning tenant
- `specs/077-stancl-tenancy-adoption/spec.md`

## Description

The Platform Admin staff requests validate `tenant_id` and `role_id` as independent global foreign keys. They never require the selected role to belong to the selected tenant. Store and update therefore accept a tenant-A staff record linked to tenant B's role, despite spec 028 having partitioned roles specifically to prevent cross-tenant assignment.

Update also permits changing `tenant_id`; if an existing address is present, the service updates the staff row through a separate model instance and writes the address with the pre-update model's old tenant ID, preserving a split tenant identity.

## Evidence

- Both Admin requests use plain `exists:tenants,id` and `exists:tenant_roles,id` rules without a correlated `where tenant_id = ...` condition.
- `TenantAdminService::createOne()` persists the validated pair unchanged.
- `updateOne()` accepts a null service tenant guard for Platform Admin, updates the staff record, then uses the previously loaded `$tenantAdmin->tenant_id` for address upsert.
- `TenantAdmin::role()` has no database constraint ensuring the role's `tenant_id` matches the staff row.
- Permission checks consume the attached role directly, so the inconsistent relationship is operational rather than cosmetic.

## Expected behavior

Platform Admin may operate across tenants, but every staff/role pair must be internally single-tenant. A cross-tenant role ID is rejected, and any supported staff transfer updates all tenant-owned children atomically under an explicit transfer workflow.

## Actual behavior

An authorized Platform Admin can create or update structurally cross-tenant staff-role relationships, and tenant reassignment can leave address ownership stale.

## Why it matters

The role catalog and permission assignment cross an isolation boundary, staff may receive the wrong permission set, and downstream automatic scopes can hide inconsistent child data rather than repair it.

## Root cause

The post-028 tenant-role constraint was added only to tenant-facing FormRequests and imports; the Platform Admin CRUD validation was not migrated to correlated tenant validation or an explicit transfer workflow.

## Reproduction / Failure scenario

1. Create tenant A and tenant B, each with its own role.
2. As Platform Admin, POST a tenant-admin using tenant A's ID and tenant B's role ID.
3. Both independent `exists` rules pass and the service persists the pair.
4. Load the account: its tenant is A while permission checks use B's role definition.

## Suggested direction

Use correlated `Rule::exists('tenant_roles', 'id')->where('tenant_id', validated tenant_id)` validation for both Admin requests. Decide whether tenant reassignment is supported; if so, expose a dedicated transactional transfer operation that validates the new role and rewrites every direct tenant-owned child consistently.

## Tests required

- Admin create/update reject a role belonging to a different tenant.
- Same-tenant role assignment succeeds.
- A tenant transfer cannot leave an address or other tenant-owned child on the former tenant.
- Direct service calls cannot persist an inconsistent tenant/role pair.

## Affected modules

- Auth — authorizes the staff account through the attached role.
- Tenant — owns the target tenant and staff-owner relationships.

## Dependencies / Related findings

- [DATA-001](DATA-001-platform-validation-conflicts-with-tenant-uniqueness.md)

## Recommendation

Fix before release because the Platform Admin path can recreate the cross-tenant role linkage that spec 028 was intended to eliminate.

## Acceptance criteria

- Every persisted TenantAdmin role belongs to the same `tenant_id`.
- Admin store and update return 422 for a foreign-tenant role.
- Tenant reassignment is either rejected or performed by one explicit atomic workflow.
- Direct service-level persistence retains the same invariant.

## Review status update

Fixed on 2026-08-14. Both `StoreTenantAdminRequest` and `UpdateTenantAdminRequest` (Admin surface) now validate `role_id` with `Rule::exists('tenant_roles', 'id')->where('tenant_id', $tenantId)`, correlated to the submitted `tenant_id`, so a foreign-tenant role now returns 422 instead of persisting. `TenantAdminService::updateOne()` also now calls `$tenantAdmin->refresh()` before the address upsert, so a tenant reassignment writes the address with the tenant_id actually persisted in that request rather than the pre-update value — closing the stale-address-ownership half of the finding. An explicit dedicated transfer workflow (as one alternative in "Suggested direction") was not built; the chosen resolution instead makes the existing update path internally consistent.

