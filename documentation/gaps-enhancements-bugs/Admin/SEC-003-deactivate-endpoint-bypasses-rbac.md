# [SEC] Deactivate endpoint bypasses RBAC

**Module:** Admin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Controllers/AdminController.php:31-38`
- `Modules/Admin/App/Http/Controllers/AdminController.php:153-173`
- `Modules/Admin/routes/admin-api.php:41-51`

**Related code:**
- `Modules/Admin/App/Services/AdminService.php:38-41`
- `Modules/Admin/App/Repositories/AdminRepository.php:78-84`
- `Modules/Admin/config/acl.php:26-54`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/business-requirements/platform-admin.md:109-117`
- `documentation/modules/admin.md:291-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — incorrectly states every Admin action has a permission check

## Description

`POST /api/admin/v1/admins/{id}/deactivate` is registered and protected by `auth:admin-api`, but `deactivateAdmin` is absent from every permission middleware `only()` list. The controller therefore lets any authenticated platform admin mutate any administrator's active state, including a super administrator or the caller.

## Evidence

- The constructor maps permission middleware to index/show/store/update/destroy/export/import only.
- The route exposes `deactivateAdmin` as a separate mutation.
- The action passes the arbitrary route ID directly to a service/repository toggle.
- The ACL catalog contains no dedicated deactivate capability, and the action does not reuse `admins.update`.

## Expected behavior

Every protected Admin mutation requires a declared, seeded permission key, plus protected-target checks appropriate to privileged identities.

## Actual behavior

Authentication alone is sufficient to change the active state of any administrator record.

## Why it matters

This is a direct authorization bypass. A minimally privileged or compromised admin account can deny platform access to higher-privileged operators and potentially remove the only usable emergency administrator.

## Root cause

Method-scoped middleware lists were not kept in sync when the custom deactivate action was added, and no service-level authorization provides defense in depth.

## Reproduction / Failure scenario

1. Create an active admin whose custom role has no permissions.
2. Authenticate under `admin-api`.
3. POST `/api/admin/v1/admins/1/deactivate`.
4. The repository flips the target's active flag despite the caller lacking every Admin permission.

## Suggested direction

Add a dedicated status-management permission (or explicitly map a documented existing capability), enforce it on the route/action, and apply the protected-identity/grant policy in the service so middleware omissions cannot expose the mutation.

## Tests required

- Authenticated admins without the status capability receive 403 and no row changes.
- Authorized status changes still reject protected/self/last-admin targets as policy requires.
- Every custom Admin route is covered by an assertion proving its exact permission middleware.

## Affected modules

- Auth and AuditLog.

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)
- [BUG-002](BUG-002-deactivate-route-reactivates-inactive-admins.md)

## Recommendation

Fix immediately — any authenticated platform admin can currently perform this privileged mutation.

## Acceptance criteria

- The route has a catalogued, seeded permission enforced before controller execution.
- Service authorization rejects forbidden targets independently of middleware.
- Denied requests leave status unchanged and return the standard 403 envelope.
