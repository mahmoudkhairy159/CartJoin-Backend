# [DATA] Deleting an in-use role orphans admins

**Module:** Admin
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Services/RoleService.php:85-107`
- `Modules/Admin/Database/migrations/2024_02_13_092951_create_admins_table.php:28-38`

**Related code:**
- `Modules/Admin/App/Models/Role.php:71-77`
- `Modules/Admin/App/Models/Admin.php:113-142`
- `Modules/Admin/tests/Feature/RoleControllerTest.php:177-194`

**Related documentation:**
- `documentation/modules/admin.md:83-108`
- `documentation/business-requirements/platform-admin.md:109-124`

**Related specs:**
- `specs/025-admin-audit/spec.md` — protects only numeric super-role ID 1

## Description

`admins.role_id` is an indexed soft reference with no foreign key. `RoleService::deleteOne()` blocks only `Role::SUPER_ADMIN_ID`; it neither rejects an assigned role nor atomically reassigns its administrators. Deleting any other in-use role therefore leaves dangling role IDs.

## Evidence

- The Admin migration creates `role_id` as an unsigned integer and index, without `constrained()`.
- Role exposes an `admins()` relation, so assignment is directly discoverable.
- Delete checks only ID 1, finds the role, and delegates to hard deletion.
- `Admin::hasPermission()` returns false when the now-missing role relation resolves to null.
- The existing success test deletes only a newly created unassigned role.

## Expected behavior

An in-use role cannot be removed silently. Deletion is rejected with assignment counts or requires an explicit, validated, atomic reassignment that preserves at least one viable privileged administrator.

## Actual behavior

The role row disappears while assigned administrators retain invalid `role_id` values and lose all permissions.

## Why it matters

Deleting a widely assigned role can lock operators out of platform workflows, corrupt referential integrity, and make account/role APIs return missing relationships. Deleting role 2 can disable the seeded Supervisor population despite the special-case role-1 check.

## Root cause

The schema deliberately omitted referential enforcement, but the service did not replace it with an assignment-aware lifecycle policy.

## Reproduction / Failure scenario

1. Assign an administrator to a custom role with at least one permission.
2. Delete that role through the authorized endpoint.
3. The role deletion succeeds.
4. Reload the administrator: `role` is null and every permission check fails while `admins.role_id` still contains the deleted ID.

## Suggested direction

Prefer an explicit FK with an appropriate restriction and keep a service-level assignment check for a clear API response. If reassignment is supported, require a replacement role and update all affected admins in one transaction under privilege/last-admin rules.

## Tests required

- Deleting an assigned role is rejected without changing role or admin rows.
- Explicit reassignment, if supported, is atomic and authorization-safe.
- Protected/all-permission and last-viable-role invariants cover every relevant role, not only ID 1.

## Affected modules

- Auth and AuditLog.

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)

## Recommendation

Fix before production — role deletion can corrupt privileged identity assignments and cause mass lockout.

## Acceptance criteria

- No administrator can reference a nonexistent role.
- In-use role removal has an explicit reject-or-atomic-reassign contract.
- The database and service independently defend referential and protected-admin invariants.
