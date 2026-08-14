# [SEC] Profile update bypasses current-password proof

**Module:** Auth
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Http/Requests/Admin/AuthUpdateAdminRequest.php:12-33`
- `Modules/Auth/App/Http/Requests/Vendor/UpdateVendorAdminRequest.php:11-24`
- `Modules/Auth/App/Services/Admin/AuthService.php:73-88`
- `Modules/Auth/App/Services/Vendor/AuthService.php:76-88`

**Related code:**
- `Modules/Auth/App/Services/Admin/AuthService.php:96-108`
- `Modules/Auth/App/Services/Vendor/AuthService.php:90-100`
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminRequest.php:28-37`

**Related documentation:**
- `documentation/workflows/authentication.md:165-176`
- `documentation/modules/auth.md:81-89`

**Related specs:**
- `specs/026-auth-audit/spec.md` — treated profile and change-password flows as compliant

## Description

Admin, Vendor, and reused Tenant profile requests accept a new password, and profile services persist it without `old_password`. Separate change-password endpoints require current-password proof, so the profile route is a parallel bypass.

## Evidence

- Profile requests accept confirmed strong `password` but no `old_password`.
- Profile controllers pass password to services/repositories.
- Dedicated change-password services explicitly call `Hash::check()`.

## Expected behavior

Profile endpoints cannot change credentials. Password changes use one reauthenticated workflow and revoke other sessions.

## Actual behavior

Possession of a bearer token is enough to permanently replace the account password through update-info.

## Why it matters

A stolen session can lock out the legitimate platform/vendor/tenant operator without knowing the current credential.

## Root cause

Password was included in generic profile DTOs despite a dedicated security operation.

## Reproduction / Failure scenario

1. Obtain an Admin or Vendor JWT without the password.
2. Submit update-info with required profile values and a new password.
3. The service updates it without old-password verification.
4. The legitimate credential stops working.

## Suggested direction

Remove password from profile allowlists and centralize all password writes behind current-password/OTP/step-up proof plus session revocation.

## Tests required

- Profile payloads cannot change password for any guard.
- Dedicated changes require correct proof and revoke documented sessions.
- Wrong/missing proof leaves hashes unchanged.

## Affected modules

- Admin, TenantAdmin, and VendorAdmin.

## Dependencies / Related findings

- [SEC-001](SEC-001-issued-jwts-survive-account-security-changes.md)
- [SEC-003](SEC-003-tenant-profile-update-allows-self-assigned-roles.md)

## Recommendation

Fix before production — bearer-token theft currently enables permanent credential takeover.

## Acceptance criteria

- Profile updates have no credential fields.
- Every password write uses approved proof and one canonical policy.
- Successful changes revoke other active sessions.

## Resolution

Removed the `password` field entirely from `AuthUpdateAdminRequest` and
`UpdateVendorAdminRequest` (Tenant already got a clean, password-free request
as part of the SEC-003 fix). `Admin\AuthController::update()`'s explicit
`$request->only(...)` allowlist no longer includes `password` either. All
credential writes now only reach the model through the dedicated
change-password endpoints, which already require `Hash::check($old_password, ...)`.
Session revocation on a successful password write is now automatic via
SEC-001's `token_version` mechanism (`HasTokenVersion` bumps the stamp whenever
`password` changes, invalidating every other issued token for that actor).
