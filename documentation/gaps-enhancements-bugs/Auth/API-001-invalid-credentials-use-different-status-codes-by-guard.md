# [API] Invalid credentials use different status codes by guard

**Module:** Auth
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Http/Controllers/Admin/AuthController.php:32-53`
- `Modules/Auth/App/Http/Controllers/Tenant/AuthController.php:32-49`
- `Modules/Auth/App/Http/Controllers/Vendor/AuthController.php:32-49`
- `Modules/Auth/App/Http/Controllers/User/AuthController.php:32-53`

**Related code:**
- `Modules/Auth/App/Services/Admin/AuthService.php:41-49`
- `Modules/Auth/App/Services/User/AuthService.php:56-75`

**Related documentation:**
- `documentation/workflows/authentication.md:20-44`
- `documentation/modules/auth.md:60-79`

**Related specs:**
- `specs/026-auth-audit/spec.md` — requires identical generic failure behavior but preserved divergent controllers

## Description

The same invalid-credential exception code is exposed differently: Tenant and Vendor return HTTP 401, while Admin and User translate it to a validation-style HTTP 422. The workflow documents 401 and the module claims unified guard behavior.

## Evidence

- Admin/User match service code 401 but call `errorResponse(..., 422)`.
- Tenant/Vendor map code 401 to HTTP 401.
- All represent the same failed authentication condition.

## Expected behavior

All guards expose one documented status/envelope for invalid credentials, while keeping nonexistent and wrong-password cases indistinguishable.

## Actual behavior

Clients must branch by guard for the same authentication failure and cannot rely on the common workflow contract.

## Why it matters

SDK/interceptor behavior, retry logic, and security monitoring disagree across actor surfaces.

## Root cause

Enumeration-safe messages were normalized without normalizing controller HTTP status mappings.

## Reproduction / Failure scenario

1. Submit a valid identity with wrong password to all four login routes.
2. Admin/User return 422.
3. Tenant/Vendor return 401.
4. The supposedly unified contract diverges.

## Suggested direction

Define one guard-agnostic authentication-failure response mapper and reuse it across controllers.

## Tests required

- All guards return identical status/shape for wrong and nonexistent identities.
- Validation errors remain distinguishable from authentication failure.
- Client contract tests cover all four surfaces.

## Affected modules

- All API clients and actor modules.

## Dependencies / Related findings

- [SEC-005](SEC-005-password-reset-requests-enumerate-privileged-identities.md)

## Recommendation

Schedule for next release — normalize the public authentication contract.

## Acceptance criteria

- One documented status/envelope represents invalid credentials across all guards.
- Enumeration parity remains intact.
- Controller mappings cannot drift independently.

## Resolution

Admin and User `AuthController::login()` now map the shared 401 service
exception code to an actual HTTP 401 response (matching Tenant and Vendor)
instead of translating it to a validation-style 422. The message body is
unchanged (still the guard's existing generic "invalid credentials" copy), so
enumeration parity between unknown-identity and wrong-password is preserved —
only the transport status code changed.
