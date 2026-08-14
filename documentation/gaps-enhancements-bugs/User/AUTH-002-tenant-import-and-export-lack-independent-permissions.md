# [AUTH] Tenant import and export lack independent permissions

**Module:** User
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Http/Controllers/Tenant/UserController.php:46-54`
- `Modules/User/config/tenant_acl.php:3-25`
- `Modules/User/routes/tenant-api.php:17-35`

**Related code:**
- `Modules/TenantAdmin/App/Models/TenantAdmin.php:174-188`

**Related documentation:**
- `.specify/memory/constitution.md:72-85`
- `documentation/workflows/user-management.md:38-60`
- `documentation/modules/user.md:8-15`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

Tenant ACL defines only show/create/update/destroy. The controller nevertheless checks `users.export` for export—a key custom roles cannot select—and authorizes both import and import preview through broad `users.create`. There is no independent `users.import` capability despite the bulk credential/data impact.

## Evidence

- `tenant_acl.php` contains no import or export entries.
- `exportUsers()` requires `tenantPermission:users.export`.
- `importUsers()` and `validateImportUsers()` require `users.create`.
- Custom roles authorize only keys present in their permissions array; all-permission roles bypass the catalog issue, masking it in broad-role testing.
- Documentation says tenant staff can import/export and describes the tenant ACL as using the same `users.*` permissions.

## Expected behavior

Bulk import, preview, and export have explicit cataloged permissions aligned with their sensitivity. Ordinary single-user creation does not automatically grant bulk credential provisioning.

## Actual behavior

Custom roles cannot be intentionally granted export, while any role allowed to create one customer can upload and process bulk imports.

## Why it matters

Export is unusable for least-privilege custom roles, and create permission silently expands into bulk account/data operations. This prevents an accurate tenant RBAC policy.

## Root cause

Routes/controller middleware were added without updating the tenant ACL catalog or defining bulk-operation permission semantics.

## Reproduction / Failure scenario

1. Create a custom tenant role from the exposed ACL catalog.
2. There is no `users.export` or `users.import` key to grant.
3. Grant `users.create`; the actor can now call import and preview.
4. Omit create; export still fails because the checked key is absent from any custom role assembled from the catalog.

## Suggested direction

Add explicit tenant import/export permission keys, decide whether preview shares import or gets its own read-sensitive key, migrate role catalogs safely, and map each route to the narrowest capability.

## Tests required

- A custom role can be granted export without create/import.
- Create alone does not grant bulk import.
- Import permission covers execution and the chosen preview policy only.
- All missing permissions return the standard 403 envelope.

## Dependencies / Related findings

- [SEC-001](SEC-001-imports-create-verified-accounts-with-a-universal-password.md)

## Recommendation

Fix before production — tenant bulk-data capabilities cannot currently be delegated safely.

## Acceptance criteria

- Tenant ACL exposes every checked User permission key.
- Import and export are independently grantable.
- Controller middleware matches the approved capability matrix.
- Custom-role tests cover positive and negative boundaries.

## Review status update

Fixed on 2026-08-14. Added `users.export` and `users.import` to `Modules/User/config/tenant_acl.php` (both reuse the existing `user::app.users.export`/`.import` lang labels already used by the Admin catalog). `Modules/User/App/Http/Controllers/Tenant/UserController.php` now gates `importUsers`/`validateImportUsers`/`importPreviewStatus` behind a new `tenantPermission:users.import` middleware entry instead of `users.create`, so ordinary single-user creation no longer implicitly grants bulk import; `users.export` was already checked correctly and is now actually grantable from the catalog.
