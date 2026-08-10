# [DATA] Permission type is a string closed set

**Module:** Admin
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/Database/migrations/2024_02_12_095025_create_roles_table.php:14-24`
- `Modules/Admin/App/Models/Role.php:32-43`

**Related code:**
- `Modules/Admin/App/Http/Requests/Role/StoreRoleRequest.php:37-38`
- `Modules/Admin/App/Http/Requests/Role/UpdateRoleRequest.php:39-40`
- `Modules/Admin/App/Services/RoleService.php:29-35`

**Related documentation:**
- `AGENTS.md:225-229`
- `documentation/modules/admin.md:102-108`

**Related specs:**
- `specs/025-admin-audit/spec.md` — explicitly left `permission_type`/permissions design unchanged

## Description

`permission_type` is the closed set `all|custom`, but it is persisted as a nullable string and represented by string constants. The repository convention requires PHP integer-backed enums and non-null `tinyInteger` storage for every enum/closed-set field.

## Evidence

- The migration declares a nullable `string('permission_type')`.
- The model defines raw `'all'` and `'custom'` constants rather than an enum/cast.
- Request and service comparisons repeat those string values.
- There is no database constraint preventing null or arbitrary values from non-FormRequest writers.

## Expected behavior

A standard integer-backed enum defines valid types beginning at 1, the migration stores a non-null tiny integer, and the model casts it consistently.

## Actual behavior

The database accepts null/arbitrary strings and domain validation is duplicated across callers.

## Why it matters

Invalid values can place a role in neither authorization branch, silently denying access. The representation also diverges from the platform-wide closed-set migration and API conventions.

## Root cause

The RBAC schema predates the project's standardized enum persistence rule and was excluded from the historical audit's scope.

## Reproduction / Failure scenario

1. Insert or update a role outside the two FormRequests with `permission_type = NULL` or `ALL`.
2. The database accepts it.
3. `Admin::hasPermission()` matches neither exact string branch.
4. Assigned administrators lose effective permissions unexpectedly.

## Suggested direction

Introduce an integer-backed `RolePermissionType` enum with the project's helper methods, migrate existing values safely, make the column non-null tiny integer, and cast/use the enum throughout validation and authorization.

## Tests required

- Migration maps `all` and `custom` without changing effective permissions.
- Invalid/null database values are rejected.
- API serialization and authorization cover both enum cases.
- Rollback preserves a valid reversible mapping.

## Dependencies / Related findings

None identified.

## Recommendation

Schedule for next release — align this security-sensitive closed set with enforced project conventions.

## Acceptance criteria

- Permission type is a non-null integer-backed enum stored as tiny integer.
- No write path can persist an unsupported state.
- Existing roles retain exactly their pre-migration authorization semantics.
