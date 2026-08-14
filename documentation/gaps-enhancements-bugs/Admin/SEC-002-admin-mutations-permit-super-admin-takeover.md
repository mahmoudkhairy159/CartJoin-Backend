# [SEC] Admin mutations permit super-admin takeover

**Module:** Admin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Controllers/AdminController.php:31-38`
- `Modules/Admin/App/Http/Requests/Admin/StoreAdminRequest.php:16-38`
- `Modules/Admin/App/Http/Requests/Admin/UpdateAdminRequest.php:22-39`
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:199-296`

**Related code:**
- `Modules/Admin/App/Http/Requests/Role/StoreRoleRequest.php:37-38`
- `Modules/Admin/App/Http/Requests/Role/UpdateRoleRequest.php:39-40`
- `Modules/Admin/App/Models/Admin.php:127-142`
- `Modules/Admin/App/Models/Role.php:32-43`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/business-requirements/platform-admin.md:109-117`
- `documentation/modules/admin.md:303-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — explicitly left the RBAC model outside scope

## Description

Admin CRUD and import authorize only the action key, then accept any existing `role_id`, arbitrary target identity, status flags, and a caller-chosen password. There is no protected-super-admin policy, privilege ceiling, self-target restriction, current-password step-up, or last-privileged-admin invariant. A role creator can likewise select `permission_type = all` without proving that the actor may grant every catalog permission.

## Evidence

- `admins.create`, `admins.update`, `admins.destroy`, and `admins.import` are independent middleware capabilities.
- Store accepts any role, active/block state, and caller-known password.
- Update can change any target's role, password, active state, and blocked state.
- Import locates an existing account by email/username/phone, then updates role, status, and any supplied password; it does not require `admins.update`.
- `Admin::hasPermission()` grants every permission whenever the assigned role type is `all`.

## Expected behavior

Account and role administration enforces a service-level grant ceiling and protected-identity policy: an actor cannot create, assign, modify, disable, credential-reset, or delete an identity/role more privileged than the actor, and dangerous changes require dedicated capabilities and step-up controls.

## Actual behavior

An actor holding a narrow creation, update, import, or role-management permission can obtain or create an all-permission account, reset another administrator's credential, demote the protected role, or remove the last viable privileged identity.

## Why it matters

This turns delegated administration into platform-wide privilege escalation and account takeover. Action-level ACL middleware cannot contain the result because the newly assigned `all` role bypasses every permission key.

## Root cause

RBAC protects endpoint verbs but has no authorization policy over the sensitivity of the target account, assigned role, granted permission set, or credential operation.

## Reproduction / Failure scenario

1. Give a custom-role operator only `admins.create`.
2. POST a valid admin payload with `role_id: 1` and a known strong password.
3. The account is created under the all-permission super role.
4. Log in as the new account and access any platform-admin capability.

## Suggested direction

Introduce a centralized privileged-identity/grant policy in the Admin service layer. Separate credential reset, status, role assignment, import update, and destructive operations into explicit permissions; enforce actor-versus-target rank, permission-set subset rules, protected role/account rules, last-admin safety, and step-up authentication.

## Tests required

- A restricted actor cannot assign role 1 or an `all` role through create, update, or import.
- An actor cannot grant permissions they do not possess or modify a more privileged target.
- Password/status/role changes require their dedicated permission and any required step-up.
- The last protected administrator and protected role cannot be disabled, demoted, deleted, or made unusable.

## Affected modules

- Auth and AuditLog.

## Dependencies / Related findings

- [SEC-003](SEC-003-deactivate-endpoint-bypasses-rbac.md)
- [DATA-001](DATA-001-deleting-an-in-use-role-orphans-admins.md)
- [DATA-002](DATA-002-role-payloads-accept-unknown-permission-keys.md)

## Recommendation

Fix immediately — delegated CRUD/import permissions currently yield all-permission platform takeover.

## Acceptance criteria

- Every sensitive mutation evaluates actor, target, requested role, and requested permission set.
- No narrow capability can create or seize a more privileged identity.
- Protected and last-viable administrator invariants hold across CRUD and import.
- Security-sensitive changes are independently permissioned, step-up protected where required, and auditable.
