# [BUG] Preferences route targets a missing controller method

**Module:** User
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/routes/user-api.php:18-27`
- `Modules/User/App/Http/Controllers/User/UserController.php:18-180`

**Related code:**
- `Modules/User/App/Models/User.php:43-77`
- `Modules/User/App/resources/User/User/UserResource.php:31-39`

**Related documentation:**
- `documentation/workflows/customer-management.md:26-36`
- `documentation/modules/user.md:240-265`
- `documentation/business-requirements/customer.md:32-38`

**Related specs:**
- `specs/029-user-audit/spec.md` — assumed the existing preferences behavior would remain unchanged

## Description

The authenticated route `POST /api/user/v1/me/update-preferences` dispatches to `UserController::updatePreferences`, but that method does not exist. A whole-repository search found no alternate controller implementation. The model/resource expose `dark_mode`, and the workflow advertises preferences management, so this is a broken public contract rather than an unused route.

## Evidence

- The route names the missing `updatePreferences` action.
- The complete controller defines only `get`, `updateImage`, `updateLanguage`, `update`, and `deleteAccount`.
- `dark_mode` is fillable and returned to the customer, but no request/service path updates it.
- Both customer requirements and module/workflow documentation promise preference management.

## Expected behavior

The documented endpoint invokes a typed FormRequest and service method to update the authenticated customer's supported preferences with the standard response envelope.

## Actual behavior

Laravel cannot dispatch the route to a controller method, producing an exception/500 instead of updating preferences.

## Why it matters

Customer settings screens cannot persist their advertised UI preferences, and clients receive a server error from a documented authenticated endpoint.

## Root cause

The route and schema survived while the controller/service implementation was never added or was removed without deleting the contract.

## Reproduction / Failure scenario

1. Authenticate as a customer.
2. POST `{ "dark_mode": 1 }` to `/api/user/v1/me/update-preferences`.
3. Route dispatch attempts to invoke `updatePreferences` on `UserController`.
4. The method is absent, so no preference is persisted and the request fails.

## Suggested direction

Implement the documented preference action through FormRequest → `UserServiceInterface` → service/repository with a strict allowlist, or remove the route/docs/schema contract if the feature has been deliberately withdrawn.

## Tests required

- Authenticated customers can update each supported preference.
- Invalid/unknown values return the project 422 envelope.
- One customer cannot modify another customer's preferences.
- Unauthenticated requests return 401 and the route never returns a dispatcher error.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — a documented customer endpoint is currently non-dispatchable.

## Acceptance criteria

- Every registered route resolves to a real controller method.
- Preferences have explicit validation and service ownership.
- The successful response reflects persisted values.
- Route, documentation, and feature tests agree on the supported fields.

## Review status update

Fixed on 2026-08-14. Added `UserController::updatePreferences()` (`Modules/User/App/Http/Controllers/User/UserController.php`) backed by a new `UpdateUserPreferencesRequest` (`dark_mode` required boolean) → `UserServiceInterface::updateUserPreferences()` → `UserRepository::updateUserPreferences()`, which persists `dark_mode` and returns the updated resource, matching the existing `updateLanguage()` pattern. `dark_mode` is currently the only supported preference (matches the model/resource surface at the time of audit); no other undocumented preference fields exist to add.
