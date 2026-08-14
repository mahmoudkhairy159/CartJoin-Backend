# [SEC] Issued JWTs survive account security changes

**Module:** Auth
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/Admin/AuthService.php:91-140`
- `Modules/Auth/App/Services/Tenant/AuthService.php:113-139`
- `Modules/Auth/App/Services/Vendor/AuthService.php:102-128`
- `Modules/Auth/App/Services/User/AuthService.php:96-107`
- `Modules/Auth/App/Services/User/AuthService.php:206-217`

**Related code:**
- `config/jwt.php:95-114`
- `config/jwt.php:214`
- `vendor/php-open-source-saver/jwt-auth/src/JWTGuard.php:96-113`

**Related documentation:**
- `documentation/workflows/authentication.md:178-192`
- `documentation/modules/auth.md:128-166`

**Related specs:**
- `specs/026-auth-audit/spec.md` — declared JWT mechanics compliant and left invalidation outside scope

## Description

All four guards check blocked/deleted/active state only during password login. Authenticated middleware later accepts a valid JWT by subject ID and model type; it does not re-check actor status or a session/version marker. Logout blacklists only the presented token. Deactivation, soft deletion, password change/reset, role/owner changes, and administrative blocking therefore leave every other issued token valid, and refresh can extend the session while the token is accepted.

## Evidence

- JWT TTL defaults to 43,200 minutes (30 days), blacklist is enabled, and no actor has an auth/session version field.
- Guard resolution retrieves the current provider model by `sub`; status is not part of installed guard validation.
- Change/reset methods update passwords without invalidating other tokens.
- Self-delete logs out only the current request token; administrative status changes occur outside Auth and revoke none.

## Expected behavior

Every request and refresh enforces current actor/parent status, and security-sensitive mutations invalidate all affected sessions through a per-subject token version or revocation registry.

## Actual behavior

A copied token can remain usable for up to the configured lifetime after its account is blocked, deactivated, deleted, credential-reset, or otherwise revoked.

## Why it matters

Account suspension and incident password reset do not contain an attacker. This is a direct authentication-control bypass across platform, tenant, vendor, and customer surfaces.

## Root cause

JWT validity is tied only to signature/expiry/blacklist entry and subject model class, not mutable account security state.

## Reproduction / Failure scenario

1. Issue two JWTs for one actor.
2. Administratively deactivate/delete the actor or reset its password.
3. Present the second token to a protected endpoint.
4. The guard resolves the row and authenticates it because that token was never invalidated.

## Suggested direction

Add centralized guard-aware current-state middleware and per-actor session version/revoked-at claims checked on every request and refresh. Increment/revoke atomically for password, status, deletion, role/ownership, and compromise events.

## Tests required

- Every guard rejects old tokens immediately after block, deactivate, delete, password reset/change, and protected role/ownership changes.
- Refresh cannot revive a revoked or ineligible subject.
- Logout-one versus logout-all behavior is explicit and tested across concurrent tokens.

## Affected modules

- Admin, TenantAdmin, VendorAdmin, User, Tenant, and Vendor.

## Dependencies / Related findings

- `../Admin/SEC-002-admin-mutations-permit-super-admin-takeover.md`

## Recommendation

Fix immediately — database security changes currently do not terminate compromised sessions.

## Acceptance criteria

- Actor eligibility and token version are checked on every authenticated request.
- All security mutations revoke the documented session scope atomically.
- Revoked tokens return the standard unauthenticated response and cannot refresh.

## Resolution

Added a per-actor `token_version` column (Admin, TenantAdmin, VendorAdmin, User)
via `App\Traits\HasTokenVersion`, which increments it automatically whenever
`password`, `blocked`, `is_active`, `deleted_by_user_at`, or (for staff guards)
`role_id` changes on the model — regardless of which module/controller made the
change, since it hooks Eloquent's `updating` event. Every JWT carries the
current `token_version` as a `tkv` custom claim (`getJWTCustomClaims()`). A new
`jwt-strict` guard driver (`Modules\Auth\App\Guards\VersionedJwtGuard`,
registered in `Auth\AuthServiceProvider`) replaces the package's `jwt` driver
for all four guards in `config/auth.php` and rejects any token whose `tkv`
claim no longer matches the persisted column — enforced on every
`Auth::guard()->user()` resolution, i.e. every protected route and refresh
across the whole codebase, not just Auth's own controllers. Refresh is already
gated behind `auth:<guard>` middleware, so a stale token cannot reach the
refresh handler at all.
