# [BUG] Customer FCM endpoint calls a missing repository method

**Module:** Auth
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/User/AuthService.php:201-204`
- `Modules/Auth/App/Http/Controllers/User/AuthController.php:83-92`
- `Modules/User/App/Repositories/UserRepository.php:14-140`

**Related code:**
- `Modules/Auth/routes/user-api.php:67-71`
- `Modules/User/App/Models/FcmToken.php`

**Related documentation:**
- `documentation/workflows/authentication.md:165-176`
- `documentation/modules/auth.md:81-89`

**Related specs:**
- `specs/026-auth-audit/spec.md` — claims User FCM parity without testing the repository call

## Description

The authenticated customer FCM endpoint calls `UserRepository::setFcmToken()`, but that method does not exist in the repository or elsewhere in User. The exception is caught and converted to generic 500.

## Evidence

- Route/controller/service form a live call chain.
- The complete UserRepository defines no `setFcmToken` implementation.
- User has an FCM model, but Auth never reaches a relation operation.

## Expected behavior

An authenticated customer can idempotently register/update a device token under its own account.

## Actual behavior

Every valid request fails at the missing repository method.

## Why it matters

Push notifications cannot target customer devices through the documented registration flow.

## Root cause

Auth retained a service call after the User repository implementation was removed or never added.

## Reproduction / Failure scenario

1. Authenticate a customer.
2. POST valid token/device data to `/me/update-fcm-token`.
3. Service invokes the missing method.
4. Controller returns 500.

## Suggested direction

Add a User-owned repository/service contract for idempotent, owner-bound device token storage and call that interface from Auth.

## Tests required

- Register, replace, duplicate, and cross-user token cases.
- Endpoint never permits an actor-supplied user ID.
- Repository failures produce a truthful API response.

## Affected modules

- User and Notification.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — restore the documented notification registration path.

## Acceptance criteria

- The called contract exists and persists tokens for only the authenticated user.
- Repeated device registration is idempotent.
- Feature tests cover the real route through persistence.

## Resolution

Added `UserRepository::setFcmToken()`, which resolves the owner strictly from
`Auth::guard('user-api')->id()` (never an actor-supplied id) and performs an
`updateOrCreate(['token' => ...], ['device_id' => ...])` against
`$user->fcmTokens()` — idempotent on repeated registration of the same token.
Also discovered and fixed an adjacent bug in the same call chain: the
controller's `UpdateFcmTokenRequest` (`Modules\User\App\Http\Requests\User\User\UpdateFcmTokenRequest`)
didn't exist either, so the route was doubly broken. Created it with the same
`token`/`device_id` validation used by the equivalent Vendor request.
