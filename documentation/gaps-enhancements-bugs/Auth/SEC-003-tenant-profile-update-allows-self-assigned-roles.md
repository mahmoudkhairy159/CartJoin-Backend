# [SEC] Tenant profile update allows self-assigned roles

**Module:** Auth
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Http/Controllers/Tenant/AuthController.php:64-77`
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminRequest.php:16-49`
- `Modules/Auth/App/Services/Tenant/AuthService.php:77-101`

**Related code:**
- `Modules/Auth/routes/tenant-api.php:17-30`
- `Modules/Auth/App/Http/Requests/Tenant/AuthUpdateTenantAdminRequest.php`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/business-requirements/tenant-admin.md`
- `documentation/modules/auth.md:81-89`

**Related specs:**
- `specs/026-auth-audit/spec.md` — treated profile flows as already working

## Description

Tenant Auth's self-profile action imports the TenantAdmin management request instead of its dedicated Auth request. That management request accepts `role_id`, `is_active`, `blocked`, password, and address fields. The Auth service writes the entire validated payload to the authenticated record with no role/grant policy.

## Evidence

- `/auth/update-info` is authentication-only self-service.
- The request allows any role belonging to the current tenant plus status/security fields.
- The controller passes all validated fields to `updateProfile()`.
- The service delegates the full array directly to repository update.
- A narrower `AuthUpdateTenantAdminRequest` exists but is not used.

## Expected behavior

Self-profile updates allow only non-privileged personal fields. Role, blocked/active state, ownership, and credential changes use separately authorized and protected workflows.

## Actual behavior

Any authenticated tenant staff member can self-assign an all-permission tenant role or alter security/status fields by including them in the profile payload.

## Why it matters

This is direct privilege escalation from any tenant account to the tenant's highest role, exposing all tenant commerce and customer operations.

## Root cause

A management-surface FormRequest was reused for self-service, and the service has no field allowlist or authorization invariant.

## Reproduction / Failure scenario

1. Authenticate a restricted tenant administrator.
2. POST `/api/tenant/v1/auth/update-info` with required profile values and the tenant's all-permission `role_id`.
3. Validation accepts the same-tenant role.
4. The repository updates the caller; subsequent permission checks grant the new role.

## Suggested direction

Use a dedicated self-profile request/DTO with a strict field allowlist and service-side mass-assignment guard. Route roles, status, and passwords through independent authorized operations with grant ceilings and token revocation.

## Tests required

- Self-profile rejects/ignores role, status, block, owner, and password fields.
- A restricted tenant admin cannot change effective permissions through Auth.
- Legitimate profile fields update without requiring management-route parameters.

## Affected modules

- TenantAdmin and AuditLog.

## Dependencies / Related findings

- [SEC-001](SEC-001-issued-jwts-survive-account-security-changes.md)

## Recommendation

Fix immediately — a normal authenticated tenant user can promote itself.

## Acceptance criteria

- Self-profile has an explicit non-security field allowlist.
- Role/status/security mutations require separate permissions and protected service policies.
- Existing restricted accounts cannot obtain new permissions through profile input.

## Resolution

`Modules\Auth\App\Http\Controllers\Tenant\AuthController::update()` now type-hints
the dedicated `Modules\Auth\App\Http\Requests\Tenant\AuthUpdateTenantAdminRequest`
(name/username/email/phone/image/birth_date only — no `role_id`, `is_active`,
`blocked`, or `password`) instead of TenantAdmin's management
`UpdateTenantAdminRequest`. Since the FormRequest's `rules()` array is the
complete allowlist and `$request->validated()` can never return an
unvalidated key, no privileged field can reach `updateProfile()` /
`AuthService::updateProfile()` regardless of what the client submits.
