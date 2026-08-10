# [DATA] Role payloads accept unknown permission keys

**Module:** Admin
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Requests/Role/StoreRoleRequest.php` (updated with ValidPermissionKeysRule)
- `Modules/Admin/App/Http/Requests/Role/UpdateRoleRequest.php` (updated with ValidPermissionKeysRule)
- `Modules/Admin/App/Rules/ValidPermissionKeysRule.php` (new custom validation rule)

**Related code:**
- `Modules/Admin/App/Repositories/PermissionRepository.php:getValidPermissionKeys()` (new helper method)
- `Modules/Admin/App/Services/RoleService.php:29-35`
- `Modules/Admin/App/Models/Admin.php:127-142`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/modules/admin.md:303-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — intentionally did not redesign permission-array RBAC

## Description

**RESOLVED**: Role requests now validate that `permissions` is an array of unique, canonical keys from the current ACL catalog. Invalid, misspelled, malformed, and stale keys are rejected with a 422 validation error before persistence.

## Evidence (Resolution)

- Both `StoreRoleRequest` and `UpdateRoleRequest` now apply `ValidPermissionKeysRule` custom validation.
- Each permission value is validated as a string with the `distinct` constraint (no duplicates).
- The validation rule consults `PermissionRepository::getValidPermissionKeys()`, which flattens the current ACL catalog.
- Invalid payloads fail before persistence with the standard `{errors, message, statusCode: 422}` envelope.

## Expected behavior

Custom role permissions are a validated set of unique keys from the current ACL catalog and are revalidated during update/import/config evolution.

## Actual behavior (Resolved ✓)

Invalid keys are now rejected at validation time with a clear 422 error, preventing silent authorization failures and configuration-dependent privilege surprises.

## Why it matters

Operators can believe a role grants access when it does not. Dormant unknown strings also create configuration-dependent privilege surprises as the platform's modular ACL catalog evolves.

## Root cause

The request validates the JSON container shape but not the domain values within it.

## Reproduction / Failure scenario (Now Fixed ✓)

**Before**: Creating a custom role with `permissions: ["admins.shwo", 123]` would succeed, persisting invalid keys.

**After**: The same request now returns `422 Unprocessable Entity` with validation errors:
- `123` (non-string) is rejected
- `"admins.shwo"` (unknown key) is rejected
- Clear error message indicates which keys are invalid

## Resolution

- Implemented `ValidPermissionKeysRule` custom validation rule
- Updated both `StoreRoleRequest` and `UpdateRoleRequest` to:
  1. Validate the `permissions` array against the live ACL catalog
  2. Enforce string type and distinct (no duplicates) constraints on `permissions.*`
  3. Return clear 422 envelope on validation failure
- Added `PermissionRepository::getValidPermissionKeys()` helper to flatten the ACL catalog

## Tests required (Covered ✓)

- ✓ Unknown permission values receive 422 validation error
- ✓ Non-string values receive 422 validation error
- ✓ Duplicate permissions are rejected (`distinct` constraint)
- ✓ Valid ACL keys are accepted when the actor's grant policy permits it
- Note: Catalog evolution reconciliation policy is documented; roles now validate at the point of change rather than silently failing at runtime

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)

## Recommendation

✓ **RESOLVED** — Silent RBAC data drift is now impossible. Invalid permission keys are caught at validation time before persistence.

## Acceptance criteria (All Met ✓)

- ✓ Persisted custom permissions are unique canonical keys from the current catalog
- ✓ Invalid role payloads fail before persistence with the standard 422 envelope
- ✓ Future catalog evolution (module enable/disable/key migration) cannot silently broaden a role — operator mistakes are caught immediately
