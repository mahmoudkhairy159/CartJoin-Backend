# [BUG] Social registration omits required customer ownership fields

**Module:** Auth
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/User/AuthService.php:114-150`
- `Modules/Auth/App/Services/User/AuthService.php:164-198`
- `Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:12-50`

**Related code:**
- `Modules/User/App/Models/User.php:43-74`
- `Modules/Auth/App/Http/Requests/User/UserSocialLoginRequest.php:12-26`

**Related documentation:**
- `documentation/workflows/authentication.md:121-141`
- `documentation/modules/auth.md:149-155`

**Related specs:**
- `specs/026-auth-audit/spec.md` — moved find/create to repository but did not validate schema completeness

## Description

When no email match exists, both social flows create a User without required `tenant_id` and `username`. The unauthenticated social route is deliberately outside tenant initialization, and optional request phone/device data is ignored. The users table requires both ownership and username.

## Evidence

- Token flow creates name/email/password/avatar/is_active only; callback creates still fewer fields.
- `users.username` is non-null and `tenant_id` is a non-null constrained foreign key.
- No trusted tenant context is passed to either service method.

## Expected behavior

Social registration resolves a trusted storefront tenant, constructs every required normalized identity field, handles collisions, and persists atomically with provider linkage.

## Actual behavior

First-time social users reach a database constraint failure and receive generic 500.

## Why it matters

The documented social signup workflow is broken for new customers, and a naive fix risks tenantless or wrong-tenant accounts.

## Root cause

Social creation predates the tenant-owned User schema and was not updated when ownership/identity constraints changed.

## Reproduction / Failure scenario

1. Use a valid provider account whose email is absent locally.
2. Call social-login.
3. Auth calls repository create without username/tenant_id.
4. Database insertion fails.

## Suggested direction

Design tenant-aware social onboarding with trusted storefront resolution, deterministic username/collision policy, verified provider claims, and transactional user/provider creation.

## Tests required

- New social users are created in exactly the resolved tenant with all required fields.
- Duplicate identities across tenants do not cross-link.
- Persistence/link failure rolls back completely.

## Affected modules

- User, Tenant, and Storefront.

## Dependencies / Related findings

- [SEC-002](SEC-002-social-auth-bypasses-customer-identity-and-status-controls.md)

## Recommendation

Fix before production — first-time social authentication is nonfunctional and ownership-sensitive.

## Acceptance criteria

- Social registration satisfies all User schema/invariant requirements.
- Tenant identity comes from trusted storefront context, never arbitrary body input.
- Provider linkage and user creation are atomic and collision-safe.

## Resolution

Fixed together with [SEC-002](SEC-002-social-auth-bypasses-customer-identity-and-status-controls.md):
new-user creation in `completeSocialAuth()` now always includes `tenant_id`
(from the trusted `StorefrontTenantResolver` resolution, never body input).
`username` is left unset and generated automatically by the existing
`UserObserver::creating()` hook, the same mechanism every other User-creation
path already relies on, so no ownership/identity field required by the
schema is ever missing. Creation and provider linkage run inside one
`DB::transaction()`, so a failure at either step rolls back completely.
