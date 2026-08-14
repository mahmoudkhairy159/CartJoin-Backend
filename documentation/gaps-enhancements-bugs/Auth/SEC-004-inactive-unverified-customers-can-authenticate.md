# [SEC] Inactive unverified customers can authenticate

**Module:** Auth
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/User/AuthService.php:41-88`
- `Modules/Auth/App/Services/User/AuthService.php:268-280`

**Related code:**
- `Modules/Auth/App/Http/Controllers/User/VerificationController.php:21-36`
- `Modules/Auth/App/Http/Controllers/User/PhoneChangeController.php:20-34`

**Related documentation:**
- `documentation/workflows/authentication.md:29-44`
- `documentation/workflows/authentication.md:121-141`

**Related specs:**
- `specs/026-auth-audit/spec.md` — did not examine the conditional inactive check

## Description

After a correct password, User Auth rejects inactivity only when `!is_active && phone_verified_at`. An inactive user whose phone is unverified therefore passes status validation and receives a normal JWT. Verification routes that might justify a limited pre-verification session are hardcoded 404 and there is no restricted-token type.

## Evidence

- Login issues a standard JWT before calling `validateUserStatus()`.
- The inactive branch additionally requires a non-null `phone_verified_at`.
- Inactive/unverified records match neither blocked nor inactive rejection.
- Verification/phone-change controllers do not implement a completion path; they return 404.

## Expected behavior

Inactive accounts cannot obtain normal customer sessions. If pre-verification access is needed, issue a narrowly scoped, short-lived verification token accepted only by working verification endpoints.

## Actual behavior

An inactive, unverified customer with valid credentials gets the same JWT and access surface as an active customer.

## Why it matters

Account activation is bypassed at the primary login boundary, allowing pending, moderated, or incompletely provisioned users into tenant commerce APIs.

## Root cause

Activation and phone-verification states were combined in one Boolean condition rather than represented as separate access policies/token types.

## Reproduction / Failure scenario

1. Create a User with `is_active = 0`, `phone_verified_at = null`, and a known password.
2. Log in with valid credentials.
3. `validateUserStatus()` does not enter the inactive branch.
4. Auth returns a normal user JWT.

## Suggested direction

Reject every inactive account from normal login. If verification sessions are required, implement explicit verification-purpose tokens and functional endpoints with a strict route allowlist.

## Tests required

- All combinations with `is_active = 0` are denied a normal JWT.
- Verified/active and unverified/pending state transitions are explicit.
- Any verification token cannot access normal customer routes.

## Affected modules

- User and Storefront.

## Dependencies / Related findings

- [SEC-002](SEC-002-social-auth-bypasses-customer-identity-and-status-controls.md)

## Recommendation

Fix immediately — inactive state is currently bypassable by leaving verification null.

## Acceptance criteria

- Normal JWT issuance always requires active status.
- Verification state never weakens the active-status requirement.
- Pending verification, if supported, uses a distinct least-privilege flow.

## Resolution

`Modules\Auth\App\Services\User\AuthService::validateUserStatus()` now rejects
every `is_active = 0` account unconditionally — the `&& $user->phone_verified_at`
condition that let an inactive-and-unverified account through has been
removed. `phone_verified_at` no longer participates in the active-status
check at all. Verification/phone-change endpoints remain the pre-existing
hardcoded 404s (out of scope here); no pending-verification session type was
introduced since none is currently reachable.
