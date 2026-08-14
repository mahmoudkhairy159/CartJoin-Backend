# [SEC] Profile phone replacement preserves stale verification

**Module:** User
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** fixed (resolved differently than proposed)
**Confidence:** high

**Location(s):**
- `Modules/User/App/Http/Requests/User/User/UpdateUserRequest.php:17-29`
- `Modules/User/App/Http/Controllers/User/UserController.php:125-145`
- `Modules/User/App/Observers/UserObserver.php:26-42`
- `Modules/Auth/App/Http/Controllers/User/PhoneChangeController.php:26-34`

**Related code:**
- `Modules/User/App/Services/UserService.php:67-70`
- `Modules/Auth/App/Services/User/AuthService.php:60-88`
- `Modules/Auth/routes/user-api.php:54-58`

**Related documentation:**
- `documentation/modules/user.md:183-189`
- `documentation/modules/user.md:310-318`

**Related specs:**
- `specs/026-auth-audit/spec.md` — records the dedicated phone-change endpoints as intentionally disabled
- `specs/029-user-audit/spec.md`

## Description

The authenticated `/me/update` profile endpoint directly accepts and persists a replacement phone. The observer normalizes the new value but does not clear `phone_verified_at`, populate `pending_phone`, or require an OTP. The dedicated Auth phone-change endpoints return 404, so no protected confirmation path compensates for this direct write.

## Evidence

- The self-service request requires a caller-supplied `phone` and validates only format/uniqueness.
- The controller sends the value to generic `updateOne()`.
- On phone changes, the observer updates `phone` and `normalized_phone` only.
- Auth accepts the normalized phone as a login identity and does not require current ownership proof.
- The stored verification timestamp belongs to the old number but remains attached to the account.

## Expected behavior

If phone changes are disabled, the profile endpoint cannot mutate phone. If enabled, the new number remains pending and unverified until a rate-limited OTP confirmation atomically promotes it; the old verified number remains authoritative until then.

## Actual behavior

A logged-in session can immediately replace its verified login phone, retain the old verification timestamp, and use the new number as an authenticated identity without OTP confirmation.

## Why it matters

A stolen or unattended session can permanently redirect a security-sensitive login/recovery identifier. Downstream code cannot trust `phone_verified_at` to attest to the currently stored number.

## Root cause

General profile mutation and verified-identity transition share the same generic update path, while the intended Auth-owned transition is disabled.

## Reproduction / Failure scenario

1. Authenticate a user whose current phone has a non-null `phone_verified_at`.
2. POST a different available phone to `/api/user/v1/me/update`.
3. Reload the row: phone and normalized phone changed, but `phone_verified_at` did not.
4. Log in with the new phone and account password without ever proving ownership of that number.

## Suggested direction

Remove phone from generic profile updates. Implement one Auth-owned pending-phone transition with OTP, uniqueness re-check at confirmation, rate limits, expiry, atomic promotion, and security notifications; or explicitly keep the feature disabled and reject all phone mutations.

## Tests required

- Generic profile update cannot directly change a verified phone.
- Requesting a change never alters the current login identity or verification timestamp.
- Only a valid, unexpired OTP promotes the pending phone atomically.
- Replayed, wrong, expired, and cross-tenant confirmations fail without state change.

## Affected modules

- Auth, Notification, Order, and any recovery/verification consumer.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — verified identity state currently does not describe the stored phone.

## Acceptance criteria

- The current phone cannot change through generic profile CRUD.
- Verification is tied to the exact confirmed phone value.
- Phone promotion has one protected, atomic workflow.
- Security-sensitive consumers can reliably distinguish pending and verified numbers.

## Review status update

Fixed on 2026-08-14, resolved differently than proposed (per product decision: disable phone changes through generic profile CRUD entirely rather than build new OTP infrastructure, matching the already-disabled dedicated Auth phone-change endpoints from spec 026). `Modules/User/App/Http/Requests/User/User/UpdateUserRequest.php` no longer accepts or validates a `phone` field at all — `rules()` now only covers `name`. Since the self-service controller submits only `$request->validated()` to `updateOne()`, `phone`/`phone_verified_at` can no longer be mutated through `POST /api/user/v1/me/update`. The OTP-gated pending-phone transition described in "Suggested direction" was not built; the `pending_phone`/`pending_phone_requested_at` columns remain unused reserved schema for a future dedicated flow.
