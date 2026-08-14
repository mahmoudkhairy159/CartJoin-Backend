# [SEC] Customer reset accepts passwords rejected by change-password

**Module:** Auth
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Http/Requests/User/ResetPasswordRequest.php:12-33`
- `Modules/Auth/App/Http/Requests/User/ChangePasswordRequest.php:12-29`

**Related code:**
- `Modules/Auth/App/Services/User/PasswordResetService.php:93-127`

**Related documentation:**
- `documentation/workflows/authentication.md:143-176`
- `documentation/modules/auth.md:81-89`

**Related specs:**
- `specs/026-auth-audit/spec.md` — did not compare credential policies

## Description

Customer change-password requires eight characters plus letter/digit/special composition, while reset-password accepts any confirmed six-character value. Once the stale type mismatch is repaired, the reset path can weaken credentials below the normal policy.

## Evidence

- Reset uses only `required|confirmed|min:6`.
- Change-password uses minimum eight and an explicit complexity closure.
- Reset writes the accepted value directly through `updatePassword()`.

## Expected behavior

One reusable customer password policy governs registration, change, reset, import, and administrative reset.

## Actual behavior

The recovery surface permits passwords rejected by authenticated credential change.

## Why it matters

Recovered accounts can be left with materially weaker credentials and clients cannot communicate one reliable policy.

## Root cause

Password validation is duplicated between FormRequests.

## Reproduction / Failure scenario

1. Complete OTP reset using `abc123` after the request-type bug is fixed.
2. Reset validation accepts six characters.
3. Submit the same value to change-password.
4. Change validation rejects it.

## Suggested direction

Extract one reusable customer password rule and apply it to every write surface.

## Tests required

- Identical weak values fail across every password path.
- Valid values pass consistently.
- Policy changes update all surfaces through one component.

## Dependencies / Related findings

- [BUG-001](BUG-001-customer-password-reset-type-hints-a-missing-request-class.md)

## Recommendation

Fix before production — recovery must not bypass credential policy.

## Acceptance criteria

- All customer password writes share one policy.
- Reset cannot persist a value rejected by change-password.
- Policy behavior is covered by a shared test dataset.

## Resolution

Extracted the complexity check into `Modules\Auth\App\Rules\StrongPasswordRule`
(implements `ValidationRule`) and applied it, plus the same `min:8` floor, to
both `ChangePasswordRequest` and `ResetPasswordRequest`. Reset previously
accepted `required|confirmed|min:6` with no complexity check; it now shares
the exact same rule set as change-password, so no value accepted by reset can
ever be rejected by change-password.
