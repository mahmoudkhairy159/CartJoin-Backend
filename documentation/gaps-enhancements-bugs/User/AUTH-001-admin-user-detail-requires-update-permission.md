# [AUTH] Admin user detail requires update permission

**Module:** User
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Http/Controllers/Admin/UserController.php:38-45`
- `Modules/User/config/acl.php:4-31`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php`
- `Modules/User/routes/admin-api.php:26-36`

**Related documentation:**
- `.specify/memory/constitution.md:72-85`
- `documentation/workflows/user-management.md:28-36`
- `documentation/modules/user.md:267-279`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

Admin `show()` appears in both the `users.show` and `users.update` middleware lists. Laravel runs both middleware entries, so a read-only administrator with the documented show permission cannot view a customer detail unless they also receive mutation authority.

## Evidence

- The first middleware applies `permission:users.show` to `show`.
- The next applies `permission:users.update` to the same method.
- ACL defines show and update as separate permissions.
- The route is a GET detail action and performs no update.

## Expected behavior

User detail requires authentication plus `users.show`; write permissions remain necessary only for their corresponding mutation endpoints.

## Actual behavior

The endpoint requires `users.show AND users.update`.

## Why it matters

Least-privilege support, audit, and read-only roles receive unexpected 403 responses, pressuring operators to overgrant update rights.

## Root cause

`show` was accidentally included in the update middleware's `only()` list.

## Reproduction / Failure scenario

1. Create an Admin role containing `users.show` but not `users.update`.
2. Authenticate with that role and GET `/api/admin/v1/users/{id}`.
3. The show check passes and the update check fails.
4. The read-only detail request returns 403.

## Suggested direction

Remove `show` from the update middleware list and add an explicit permission-boundary test for each controller action.

## Tests required

- `users.show` alone permits index and detail reads.
- `users.show` does not permit update/toggle/restore.
- `users.update` without show follows the documented read policy.
- Missing required permissions return the standard 403 envelope.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — the current mapping undermines least-privilege role design.

## Acceptance criteria

- Each Admin user action requires only its documented permission set.
- Read-only roles can read without mutation authority.
- Permission matrix tests cover every route action.

## Review status update

Fixed on 2026-08-14. Removed `show` from the `permission:users.update` middleware's `only()` list in `Modules/User/App/Http/Controllers/Admin/UserController.php`; `show` remains gated solely by `permission:users.show`, matching every other read-only action in that list.
