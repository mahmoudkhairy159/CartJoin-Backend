# [SEC] Password-reset requests enumerate privileged identities

**Module:** Auth
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Http/Requests/Admin/ForgotPasswordRequest.php:11-15`
- `Modules/Auth/App/Http/Requests/Admin/AdminResetPasswordRequest.php:11-24`
- `Modules/Auth/App/Http/Requests/Tenant/ForgotPasswordRequest.php:11-15`
- `Modules/Auth/App/Http/Requests/Vendor/VendorForgotPasswordRequest.php:11-15`

**Related code:**
- `Modules/Auth/App/Http/Requests/Admin/AdminVerifyResetPasswordRequest.php:11-16`
- `Modules/Auth/App/Http/Requests/Tenant/TenantAdminVerifyResetPasswordRequest.php:11-16`
- `Modules/Auth/App/Http/Requests/Vendor/VendorVerifyResetPasswordRequest.php:11-16`
- `Modules/Auth/App/Http/Controllers/Admin/ForgotPasswordController.php:23-43`

**Related documentation:**
- `documentation/workflows/authentication.md:143-160`
- `documentation/modules/auth.md:128-149`

**Related specs:**
- `specs/026-auth-audit/spec.md` — requires indistinguishable reset responses, but residual FormRequests defeat it

## Description

Admin, TenantAdmin, and VendorAdmin forgot/verify/reset FormRequests apply `exists:<actors>,email`. Unknown identities fail with 422 before enumeration-safe services run, while known identities reach 200/201 or OTP-specific responses. Repeating forgot for a known identity also yields an active-OTP 400 while unknown User identities continue returning generic success.

## Evidence

- Each privileged forgot request contains a direct database `exists` rule.
- Verify/reset requests repeat the same existence disclosure.
- Controllers/services contain no-op comments for unknown identities, but validation makes those branches unreachable.

## Expected behavior

Known and unknown identities have indistinguishable status, shape, timing envelope, and externally visible OTP-state behavior across forgot, resend, verify, and reset.

## Actual behavior

One request distinguishes privileged account existence through 422 versus success; repeated requests add OTP-state oracles.

## Why it matters

Attackers can build verified platform/tenant/vendor administrator lists for credential attacks and targeted social engineering.

## Root cause

Service-level enumeration protections were added without removing existence validation and externally distinct active-OTP branches.

## Reproduction / Failure scenario

1. POST forgot-password with an unknown privileged email; receive validation 422.
2. Submit a known email; receive generic success and OTP dispatch.
3. The response difference confirms the account.

## Suggested direction

Validate only identity syntax, resolve internally, normalize all public responses, and rate-limit without identity-existence-dependent output.

## Tests required

- Known/unknown inputs are identical for forgot, resend, verify, and reset.
- Active/expired/no-OTP state does not expose account existence.
- Notifications still send only for eligible real accounts.

## Affected modules

- Admin, TenantAdmin, and VendorAdmin.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — the historical enumeration requirement is not actually satisfied.

## Acceptance criteria

- No public Auth request uses an actor-existence validation rule.
- Reset responses disclose neither identity nor OTP-record existence.
- Regression tests compare complete status and JSON shape.

## Resolution

Removed the `exists:<table>,email` rule from all six Admin/Tenant/Vendor
forgot/verify/reset FormRequests — only email syntax is validated now.
Removed the `hasActiveOtpByEmail()` pre-check (and the interface method
entirely) from Admin/Vendor `ForgotPasswordController::forgot()`/`resendCode()`,
which previously returned a distinguishable 400 for a known identity with an
active OTP while unknown identities still returned generic success. All three
admin-style `resendOtpCode()` services (Admin/Tenant/Vendor) and the User
guard's `sendForgotPasswordOtp()`/`resendOtp()` now silently no-op on an
already-active OTP instead of throwing a distinguishable 400 — the same
observable result as an unknown identity, closing the resend-oracle for all
four guards, not just the three named in this finding.
