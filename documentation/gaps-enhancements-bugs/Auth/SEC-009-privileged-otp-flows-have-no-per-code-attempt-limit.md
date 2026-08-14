# [SEC] Privileged OTP flows have no per-code attempt limit

**Module:** Auth
**Category:** sec
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Traits/OtpDispatchTrait.php:31-105`
- `Modules/Admin/App/Repositories/AdminOtpRepository.php:33-92`
- `Modules/TenantAdmin/App/Repositories/TenantOtpRepository.php:26-56`
- `Modules/VendorAdmin/App/Repositories/VendorAdminOtpRepository.php:28-69`

**Related code:**
- `Modules/Auth/routes/admin-api.php:36-49`
- `Modules/Auth/routes/tenant-api.php:32-45`
- `Modules/Auth/routes/vendor-api.php:35-48`
- `Modules/User/App/Repositories/OtpRepository.php:52-107`

**Related documentation:**
- `documentation/workflows/authentication.md:143-160`
- `documentation/modules/auth.md:92-108`

**Related specs:**
- `specs/026-auth-audit/spec.md` — added per-IP throttling but no OTP-record attempt ceiling

## Description

Admin, TenantAdmin, and VendorAdmin OTP records contain no attempt/max-attempt state. Wrong guesses do not mutate the record, so the six-digit code remains usable until expiry regardless of attempts across rotating IPs. User OTPs already implement a per-record ceiling, proving the intended compensating pattern exists.

## Evidence

- Admin-style validation only loads and compares the latest OTP.
- Their repositories track expiry but never failed attempts.
- Route throttles are per IP, not per OTP/account.
- User OTP queries enforce `attempts < max_attempts` and increment on failure.

## Expected behavior

Every OTP has an atomic, actor-bound failed-attempt ceiling in addition to IP throttling; exhaustion consumes/invalidates the code.

## Actual behavior

Privileged codes can be guessed without account/record-level exhaustion until the five-minute expiry.

## Why it matters

Distributed attempts bypass the only throttle and target password reset for the platform's most privileged actors.

## Root cause

The shared admin-style trait centralized comparison/delivery but not attempt accounting.

## Reproduction / Failure scenario

1. Request an Admin reset OTP.
2. Submit wrong codes from multiple IPs below each IP limit.
3. Inspect the OTP row; no attempt state changes.
4. Continue until expiry or a correct guess.

## Suggested direction

Add atomic attempt/max-attempt/consumed state to the shared privileged OTP contract, with consistent lockout and generic responses.

## Tests required

- Wrong guesses atomically increment one record across concurrency.
- Exhausted codes can never verify/reset.
- Correct, expired, consumed, and exhausted responses remain enumeration-safe.

## Affected modules

- Admin, TenantAdmin, and VendorAdmin.

## Dependencies / Related findings

- [SEC-006](SEC-006-otp-secrets-are-stored-in-plaintext.md)

## Recommendation

Schedule for next release — add defense in depth beyond per-IP throttling.

## Acceptance criteria

- Every OTP has a finite server-enforced attempt budget.
- Attempt updates are concurrency-safe and actor/purpose bound.
- Exhaustion invalidates the code without leaking identity state.

## Resolution

Added `attempts`/`max_attempts` (unsignedSmallInteger, default `0`/`5`) to
`admin_o_t_ps`, `tenant_admin_o_t_ps`, and `vendor_admin_otps`, mirroring the
User guard's existing columns. `OtpDispatchTrait::isValidDispatchOtpCode()`
now rejects immediately once `attempts >= max_attempts` and atomically
increments `attempts` (`Model::increment()`) on every wrong guess via a new
`incrementOtpAttempts()` adapter implemented per guard. The three
`checkOtpCodeExpirationBy*Id()` repository methods now also require
`attempts < max_attempts`, so an exhausted-but-unexpired OTP no longer counts
as "active" for dispatch/verification purposes either. Responses remain
identical to the existing wrong-code/expired-code paths, so exhaustion leaks
no additional identity state.
