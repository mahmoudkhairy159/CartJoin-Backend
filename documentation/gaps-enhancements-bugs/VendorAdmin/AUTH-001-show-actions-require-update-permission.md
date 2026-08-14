# [AUTH] Show actions require update permission

**Module:** VendorAdmin
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Http/Controllers/Admin/VendorAdminController.php:33-39`
- `Modules/VendorAdmin/App/Http/Controllers/Admin/VendorRoleController.php:31-35`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:47-53`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php:17-34`
- `Modules/VendorAdmin/App/Http/Middleware/CheckPermission.php:20-39`
- `Modules/VendorAdmin/config/acl.php:10-59`
- `Modules/VendorAdmin/config/vendor_acl.php:25-64`

**Related documentation:**
- `documentation/modules/vendor-admin.md:290-316`
- `documentation/planning/04-auth-authorization.md`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Three detail actions appear in both their show and update middleware lists: Admin VendorAdmin show, Admin VendorRole show, and Vendor VendorAdmin show. Laravel applies both middleware instances, so a role with the independent read grant but no update grant receives 403.

## Evidence

- Each controller registers separate show and update middleware declarations whose `only()` sets both contain `show`.
- Admin and vendor ACL catalogs define show/update as distinct keys.
- Both permission middleware implementations reject every missing required key.
- Existing tests use all-permissions actors and do not exercise show-only roles.

## Expected behavior

Show permission alone authorizes detail reads; update permission applies only to mutations.

## Actual behavior

The three read endpoints require both show and update grants.

## Why it matters

Read-only support/operations roles cannot inspect vendor staff or role details without unnecessary write authority, undermining least privilege.

## Root cause

`show` was copied into update middleware action lists.

## Reproduction / Failure scenario

1. Create an Admin or Vendor role with the relevant `.show` key but no `.update` key.
2. Authenticate and request an existing detail record.
3. Show middleware passes; update middleware returns 403.

## Suggested direction

Remove `show` from update lists and add reusable permission-matrix tests for each controller action.

## Tests required

- Show-only actors can read each detail endpoint.
- Show-only actors cannot mutate.
- Update-only semantics follow the explicit product decision.
- No-permission and unauthenticated responses remain 403 and 401.

## Affected modules

- Admin — supplies platform permission middleware.

## Dependencies / Related findings

- None.

## Recommendation

Correct all three action maps together to prevent recurring read/write permission coupling.

## Acceptance criteria

- Detail reads require only their documented show permission.
- Mutations retain their write permission.
- Show-only regression tests cover both guards and both resource types.

## Resolution

Removed `show` from the update-only middleware `only()` lists in
`Modules/VendorAdmin/App/Http/Controllers/Admin/VendorAdminController.php`,
`Modules/VendorAdmin/App/Http/Controllers/Admin/VendorRoleController.php`,
and `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php`.
`show` is now authorized only by its own `.show` permission. Regression
tests for show-only actors were not added in this pass.

