# [SEC] OAuth provider tokens are stored in plaintext

**Module:** User
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** fixed (resolved differently than proposed)
**Confidence:** high

**Location(s):**
- `Modules/User/Database/migrations/2025_07_15_083635_create_user_auth_providers_table.php:14-22`
- `Modules/User/App/Models/UserAuthProvider.php:9-22`
- `Modules/Auth/App/Services/User/AuthService.php:114-142`
- `Modules/Auth/App/Services/User/AuthService.php:164-190`

**Related code:**
- `Modules/User/App/Models/User.php:160-163`

**Related documentation:**
- `documentation/architecture.md:302-310`
- `documentation/workflows/user-management.md:73-79`
- `documentation/modules/user.md:150-163`

**Related specs:**
- `specs/026-auth-audit/spec.md`
- `specs/029-user-audit/spec.md`

## Description

Both social-login flows persist the OAuth provider's bearer token in the ordinary `provider_token` varchar column. `UserAuthProvider` exposes it as mass-assignable data and defines neither an encrypted cast nor any equivalent at-rest protection.

## Evidence

- Auth writes `$socialUser->token` on every provider link/update.
- The migration stores that value as a plain string of up to 512 characters.
- The model's casts array is empty.
- Architecture guidance explicitly requires encryption for sensitive integration tokens.

## Expected behavior

Provider access tokens are not retained unless a concrete feature requires them. If retention is required, they are encrypted at rest, excluded from serialization/logging, minimally scoped, rotated, expired, and access-audited.

## Actual behavior

A database read or backup disclosure reveals provider bearer tokens in directly usable form for as long as the provider considers them valid.

## Why it matters

Provider tokens may authorize profile, email, or broader provider API access beyond this platform. A database compromise therefore expands into compromise of users' external accounts.

## Root cause

The social-link schema retained the provider response token as ordinary metadata without a secret-storage lifecycle.

## Reproduction / Failure scenario

1. Complete Google/Facebook/Apple social login.
2. Read the resulting `user_auth_providers` row through a database console or leaked backup.
3. The provider access token is visible as plaintext and can be replayed until provider expiry/revocation.

## Suggested direction

First determine whether later provider API calls actually need token retention. Drop the field if not. Otherwise use framework encryption/ciphertext storage, hide it from serialization, retain expiry/refresh metadata safely, limit scopes, and define revocation/rotation behavior.

## Tests required

- Social linking never stores the clear bearer token.
- Decryption is restricted to the service path that needs it.
- Model/resource/log serialization cannot expose token material.
- Rotation, expiry, unlink, and account deletion remove or revoke retained credentials.

## Affected modules

- Auth.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — external-account bearer credentials must not remain plaintext in the primary database or backups.

## Acceptance criteria

- No provider token is stored unless an approved use case requires it.
- Any retained token is encrypted at rest and hidden from all generic serialization.
- Expiry, rotation, revocation, unlink, and deletion behavior are defined and tested.
- Existing plaintext values are migrated or purged safely.

## Review status update

Fixed on 2026-08-14, resolved differently than proposed (confirmed nothing in the codebase reads `provider_token` back for later provider API calls, so it was dropped rather than encrypted). `Modules\Auth\App\Services\User\AuthService::completeSocialAuth()` no longer writes `provider_token` on link/update; `Modules/User/App/Models/UserAuthProvider.php` removed it from `$fillable`; the original `2025_07_15_083635_create_user_auth_providers_table.php` migration was edited in place (per project instruction — the database is dropped and re-migrated from scratch) to no longer create the `provider_token` column at all, rather than adding a follow-up drop-column migration.
