# [SEC] OTP secrets are stored in plaintext

**Module:** Auth
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Traits/OtpDispatchTrait.php:37-64`
- `Modules/User/App/Repositories/OtpRepository.php:18-34`
- `Modules/Admin/App/Repositories/AdminOtpRepository.php:24-30`
- `Modules/TenantAdmin/App/Repositories/TenantOtpRepository.php:17-23`
- `Modules/VendorAdmin/App/Repositories/VendorAdminOtpRepository.php:18-25`

**Related code:**
- `Modules/User/App/Models/OTP.php:11-25`
- `Modules/Admin/App/Models/AdminOTP.php:14-22`
- `Modules/VendorAdmin/App/Models/VendorAdminOtp.php:15-26`

**Related documentation:**
- `documentation/workflows/authentication.md:143-160`
- `documentation/modules/auth.md:92-108`

**Related specs:**
- `specs/026-auth-audit/spec.md` — protected comparison timing but not secret storage

## Description

All four reset/verification pipelines persist the six-digit OTP value directly and query/compare it as plaintext. Models have no hash/encrypted cast. Database readers, backups, debug dumps, or replica access can therefore recover still-valid password-reset credentials.

## Evidence

- OTP generation passes the raw code to every repository.
- Repositories write `otp => $code`; User queries `where otp = supplied` and admin-style flows load and `hash_equals` the stored raw value.
- OTP model casts cover timestamps only.

## Expected behavior

Only a one-way keyed hash/digest of an OTP is stored; the plaintext exists transiently for delivery and is never recoverable from persistent storage.

## Actual behavior

The database contains directly usable reset codes for all actor types.

## Why it matters

A read-only database compromise becomes password-reset capability for platform and tenant/vendor administrators, not merely historical data disclosure.

## Root cause

Constant-time comparison was treated as complete OTP protection while persistence remained reversible/plain.

## Reproduction / Failure scenario

1. Request a reset OTP for an administrator.
2. Read the latest actor OTP table row.
3. Submit its `otp` value to reset-password before expiry.
4. The reset succeeds.

## Suggested direction

Store an HMAC or password-style hash with purpose/actor binding; compare safely in application code, and ensure logs/jobs do not persist extra plaintext copies.

## Tests required

- Stored values never equal delivered OTPs.
- Correct/wrong/expired codes behave unchanged.
- Dumps, serialization, model arrays, and logs exclude plaintext OTPs.

## Affected modules

- Admin, TenantAdmin, VendorAdmin, and User.

## Dependencies / Related findings

- [SEC-009](SEC-009-privileged-otp-flows-have-no-per-code-attempt-limit.md)

## Recommendation

Fix before production — database read access currently yields live reset secrets.

## Acceptance criteria

- Persistent OTP values are one-way protected and actor/purpose bound.
- Plaintext exists only at generation/delivery boundaries.
- Existing active rows are invalidated safely during rollout.

## Resolution

Added `Modules\Auth\App\Support\OtpHash` (deterministic `hash_hmac('sha256',
$code, config('app.key'))`, compared with `hash_equals()`). Every OTP
repository (`Admin`, `Tenant`, `Vendor`, `User`) now persists `OtpHash::make($code)`
instead of the raw code; verification hashes the supplied code before the
lookup/comparison, so the plaintext exists only transiently at
generation/delivery. `OtpDispatchTrait::isValidDispatchOtpCode()` compares via
`OtpHash::matches()`. All four OTP models now also declare `otp` in `$hidden`
as defense in depth. Existing rows created before this change hold plaintext
in the `otp` column and will simply never match a hashed comparison again —
they are effectively invalidated on deploy without a separate migration step
(a live reset in progress at deploy time would need to be retried).
