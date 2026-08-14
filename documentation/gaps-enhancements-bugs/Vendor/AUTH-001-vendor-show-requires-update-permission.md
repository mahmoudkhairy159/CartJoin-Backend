# [AUTH] Vendor show requires update permission

**Module:** Vendor
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Resolution:** Removed `show` from the `vendors.update` middleware `only()` list in `Modules/Vendor/App/Http/Controllers/Admin/VendorController.php`; `show`, `index`, and `listDropdown` are now gated solely by `vendors.show`, and only `update`/`toggleIsActive` require `vendors.update`.

**Location(s):**
- `Modules/Vendor/App/Http/Controllers/Admin/VendorController.php:35-41`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php:17-34`
- `Modules/Vendor/config/acl.php:10-25`
- `Modules/Vendor/Tests/Feature/VendorControllerTest.php:80-100`

**Related documentation:**
- `documentation/planning/04-auth-authorization.md`
- `documentation/modules/vendor.md`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

Admin `show` is included in both the `vendors.show` and `vendors.update` middleware declarations. Laravel applies both middleware instances, so an administrator granted the separate read permission but not write permission is denied the detail endpoint.

## Evidence

- The show middleware covers `index`, `show`, and dropdown.
- The update middleware also includes `show`.
- The ACL catalog defines `vendors.show` and `vendors.update` as independent grants.
- Permission middleware rejects each missing required permission with 403.
- Existing show tests use a broadly privileged admin and do not cover a show-only role.

## Expected behavior

`vendors.show` authorizes list/detail read access; `vendors.update` is required only for mutation actions.

## Actual behavior

Vendor detail requires both show and update permissions.

## Why it matters

Read-only operations and support roles cannot inspect vendor records without being granted unnecessary write authority, undermining least privilege.

## Root cause

`show` was accidentally copied into the update middleware action list.

## Reproduction / Failure scenario

1. Create an admin role with `vendors.show` but not `vendors.update`.
2. Authenticate as that admin and request an existing vendor detail.
3. The show middleware passes, but update middleware returns 403.

## Suggested direction

Remove `show` from the update middleware `only()` list and add permission-matrix tests for read-only, write-only, neither, and both grants.

## Tests required

- Show-only admin can list and view vendor detail.
- Show-only admin cannot update or toggle activity.
- Update-only behavior follows the explicitly chosen read prerequisite.
- Unauthenticated and no-permission responses retain 401/403 semantics.

## Affected modules

- Admin — provides the shared permission middleware and role model.

## Dependencies / Related findings

- None.

## Recommendation

Correct the action map and use a reusable permission-matrix test pattern across controllers.

## Acceptance criteria

- Vendor detail requires `vendors.show` and not `vendors.update`.
- Mutation endpoints still require their write permission.
- A show-only regression test passes.

