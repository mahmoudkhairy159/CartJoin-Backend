# [BUG] Customer password reset type-hints a missing request class

**Module:** Auth
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Contracts/User/PasswordResetServiceInterface.php:5-31`
- `Modules/Auth/App/Services/User/PasswordResetService.php:10-18`
- `Modules/Auth/App/Services/User/PasswordResetService.php:93-127`

**Related code:**
- `Modules/Auth/App/Http/Controllers/User/ResetPasswordController.php:12-35`
- `Modules/Auth/App/Http/Requests/User/ResetPasswordRequest.php:10-46`

**Related documentation:**
- `documentation/workflows/authentication.md:143-160`
- `documentation/modules/auth.md:81-89`

**Related specs:**
- `specs/026-auth-audit/spec.md` — states customer reset is implemented

## Description

The interface and implementation import `Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest`, a class/file that does not exist. The controller receives the real `Modules\Auth\...\ResetPasswordRequest` and passes it to that incompatible type-hint, causing a `TypeError` before reset logic runs; the controller catches only `Exception`, not `Error`.

## Evidence

- Both contract and service name the nonexistent User-module request.
- The only live reset request is in Auth under a different class.
- The controller passes that Auth request directly to the service.

## Expected behavior

The service consumes validated primitives/DTO (or the real request type) and completes OTP-verified password reset.

## Actual behavior

A valid customer reset call terminates at the method type boundary instead of changing the password.

## Why it matters

Customer account recovery is a major authentication workflow and is unavailable.

## Root cause

The request was moved between modules without updating service/contract imports; HTTP request types also leaked into the service contract.

## Reproduction / Failure scenario

1. Obtain a valid customer reset OTP.
2. POST the correct identity, OTP, and password.
3. Controller passes the Auth request object.
4. PHP rejects it against the nonexistent/different declared class before service logic.

## Suggested direction

Make the contract accept a validated reset DTO/scalars and update both implementation and controller atomically.

## Tests required

- Valid reset changes the password and consumes OTPs.
- Wrong/expired OTP retains the password.
- Contract and controller use the same concrete input type.

## Dependencies / Related findings

- [SEC-008](SEC-008-customer-reset-accepts-passwords-rejected-by-change-password.md)

## Recommendation

Fix before production — customer password recovery cannot complete.

## Acceptance criteria

- No Auth contract references a missing class.
- Valid customer reset completes without TypeError.
- Service input is framework-decoupled and fully validated.

## Resolution

Both `PasswordResetServiceInterface::resetPassword()` and
`PasswordResetService::resetPassword()` now import and type-hint the real,
live `Modules\Auth\App\Http\Requests\User\ResetPasswordRequest` — the same
class the controller already receives and passes through — instead of the
nonexistent `Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest`.
The controller→service call now matches on a class that actually exists, so
the request completes past the method boundary.
