# [DATA] Role payloads accept unknown permission keys

**Module:** Admin
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Requests/Role/StoreRoleRequest.php:16-40`
- `Modules/Admin/App/Http/Requests/Role/UpdateRoleRequest.php:16-42`

**Related code:**
- `Modules/Admin/App/Repositories/PermissionRepository.php:7-15`
- `Modules/Admin/App/Services/RoleService.php:29-35`
- `Modules/Admin/App/Models/Admin.php:127-142`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/modules/admin.md:303-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — intentionally did not redesign permission-array RBAC

## Description

Role requests require only that `permissions` is an array when the type is custom. They do not validate each item as a distinct string or require it to exist in the merged ACL catalog returned by `core()->getACL()`. Arbitrary, misspelled, malformed, and stale keys are persisted unchanged.

## Evidence

- Both requests stop at `array` plus `required_if`; there is no `permissions.*` rule.
- The permission repository exposes the authoritative merged catalog but validation never consults it.
- The service only nulls permissions for `all`; it does not canonicalize custom keys.
- Runtime authorization uses exact `in_array` matching on the persisted values.

## Expected behavior

Custom role permissions are a validated set of unique keys from the current ACL catalog and are revalidated during update/import/config evolution.

## Actual behavior

Invalid keys save successfully, silently fail authorization, and can unexpectedly become live if a future module later registers a matching key.

## Why it matters

Operators can believe a role grants access when it does not. Dormant unknown strings also create configuration-dependent privilege surprises as the platform's modular ACL catalog evolves.

## Root cause

The request validates the JSON container shape but not the domain values within it.

## Reproduction / Failure scenario

1. Create a custom role with `permissions: ["admins.shwo", 123]`.
2. Request validation accepts the array.
3. The role persists those values.
4. The intended Admin read fails, and future catalog changes may reinterpret a dormant string.

## Suggested direction

Flatten the authoritative ACL catalog into valid keys and apply a reusable `permissions.*` allowlist rule with string/distinct constraints. Decide and test how roles are reconciled when modules remove or rename keys.

## Tests required

- Unknown, non-string, duplicate, and stale permission values receive 422.
- Every current ACL key can be assigned when the actor's grant policy permits it.
- Module enable/disable or key migration cannot silently broaden a role.

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)

## Recommendation

Schedule for next release — close silent RBAC data drift before the ACL catalog expands further.

## Acceptance criteria

- Persisted custom permissions are unique canonical keys from the current catalog.
- Invalid role payloads fail before persistence with the standard 422 envelope.
- Catalog evolution has an explicit reconciliation/migration policy.
