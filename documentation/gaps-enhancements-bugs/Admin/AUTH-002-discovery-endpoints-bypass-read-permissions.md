# [AUTH] Discovery endpoints bypass read permissions

**Module:** Admin
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Controllers/AdminController.php:31-38`
- `Modules/Admin/App/Http/Controllers/AdminController.php:103-115`
- `Modules/Admin/App/Http/Controllers/RoleController.php:35-40`
- `Modules/Admin/App/Http/Controllers/RoleController.php:136-166`
- `Modules/Admin/App/Http/Controllers/PermissionsController.php:22-43`

**Related code:**
- `Modules/Admin/routes/admin-api.php:22-51`
- `Modules/Admin/App/Repositories/PermissionRepository.php:7-15`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/business-requirements/platform-admin.md:109-117`
- `documentation/modules/admin.md:273-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — incorrectly states every action has guard plus permission middleware

## Description

The Admin dropdown, Role dropdown, unpaginated Role list, and full permission-catalog endpoint require authentication but are omitted from the corresponding `admins.show`/`roles.show` middleware lists. Any authenticated platform admin can enumerate administrator identities, role membership counts, and the complete assignable permission surface.

## Evidence

- Admin read permission covers only `index` and `show`, not `listDropdown`.
- Role read permission covers only `index` and `show`, not its two list methods.
- `PermissionsController` installs only `auth:admin-api` and returns `core()->getACL()` through its service/repository.
- All four endpoints are reachable in the Admin route group.

## Expected behavior

Every endpoint has an explicit permission contract. Alternate projections and dropdowns inherit the same read capability as the underlying resource, while permission-catalog disclosure has a documented capability appropriate to role administration.

## Actual behavior

Authentication alone grants these discovery reads even when the actor's custom role deliberately omits Admin and Role visibility.

## Why it matters

Restricted operators can enumerate privileged identities and authorization topology, undermining least privilege and giving compromised accounts useful reconnaissance.

## Root cause

Method-name allowlists protect only conventional CRUD methods, and custom list/catalog actions were not added to RBAC coverage.

## Reproduction / Failure scenario

1. Authenticate an active administrator whose custom role has an empty permission array.
2. Request `/admins/list-dropdown`, `/roles/list`, or `/permissions`.
3. Each controller passes authentication.
4. Resource or ACL data is returned despite no read permission.

## Suggested direction

Define the intended permission for every custom route and enforce it at route/controller middleware plus contract tests. Usually dropdown/list projections should share the resource's `show` permission; permission catalog access should align with role-management policy.

## Tests required

- An authenticated zero-permission admin receives 403 from every discovery endpoint.
- The documented read capability permits each intended projection and no mutation.
- A route inventory test fails when any Admin custom action lacks a permission mapping.

## Dependencies / Related findings

- [AUTH-001](AUTH-001-admin-detail-requires-update-permission.md)

## Recommendation

Fix before production — close the custom-route holes in the declared permission model.

## Acceptance criteria

- Every Admin route has guard and explicit permission enforcement.
- Dropdown/list/catalog behavior matches documented least-privilege roles.
- Permission tests cover denied and allowed paths for all custom actions.
