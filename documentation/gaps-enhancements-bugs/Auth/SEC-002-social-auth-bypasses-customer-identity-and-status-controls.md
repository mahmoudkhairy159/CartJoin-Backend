# [SEC] Social auth bypasses customer identity and status controls

**Module:** Auth
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/User/AuthService.php:114-150`
- `Modules/Auth/App/Services/User/AuthService.php:164-198`

**Related code:**
- `Modules/Auth/App/Services/User/AuthService.php:220-280`
- `Modules/User/App/Repositories/UserRepository.php:116-130`
- `Modules/Auth/App/Http/Requests/User/UserSocialLoginRequest.php:12-26`

**Related documentation:**
- `documentation/workflows/authentication.md:121-141`
- `documentation/modules/auth.md:128-155`

**Related specs:**
- `specs/026-auth-audit/spec.md` — moved social code to a service but did not audit identity/status semantics

## Description

Both social flows locate an existing customer with a global `where(email)` query and immediately issue a JWT. They never invoke the normal blocked/deleted/active checks, never require tenant context, and do not resolve by an already linked `(provider, provider_id)` identity first. A provider response with no email becomes `where email is null`, selecting the first null-email customer if one exists.

## Evidence

- Normal login calls `validateUserForLogin()` and `validateUserStatus()`.
- Social flows skip both and call `JWTAuth::fromUser()` directly.
- Provider email is used without a non-null/verified precondition.
- The lookup is tenant-agnostic even though User identities are tenant-scoped.
- The provider relation is linked only after the email-selected account is chosen.

## Expected behavior

Social authentication resolves a tenant-bound, pre-linked provider identity or performs a protected linking ceremony, verifies provider/email claims, then applies exactly the same status and session eligibility policy as password login.

## Actual behavior

Blocked, deleted, inactive, wrong-tenant, or null-email-selected customer records can receive a fresh JWT through social auth.

## Why it matters

This bypasses account moderation/deletion and can attach an external identity to the wrong customer, producing direct account takeover and tenant-boundary failure.

## Root cause

Social authentication implements a separate email-based identity and token issuance path instead of reusing canonical tenant resolution, provider linkage, and eligibility policy.

## Reproduction / Failure scenario

1. Block or soft-delete a customer that has a provider email.
2. Submit a valid provider token for that email.
3. The service finds the row, updates/creates the provider relation, and calls `fromUser()`.
4. A fresh customer JWT is returned despite the status that blocks password login.

## Suggested direction

Create one tenant-aware social identity resolver: require tenant/storefront context, resolve provider linkage first, allow email linking only under verified collision-safe rules, reject missing email when needed, and run the shared eligibility/session policy before issuance.

## Tests required

- Social auth rejects blocked, deleted, inactive, and wrong-tenant users.
- Missing/unverified provider email never selects an arbitrary null-email row.
- Provider identity collisions and email changes cannot relink another account.
- Password and social paths enforce identical eligibility.

## Affected modules

- User and Storefront.

## Dependencies / Related findings

- `../User/TENANCY-001-tenant-scoped-identities-use-tenant-agnostic-login.md`
- [BUG-002](BUG-002-social-registration-omits-required-customer-ownership-fields.md)

## Recommendation

Fix immediately — social auth is an alternate token issuer that bypasses core customer controls.

## Acceptance criteria

- Social identity resolution is provider-bound, tenant-bound, collision-safe, and status-aware.
- No ineligible or ambiguous user can receive or link a provider token.
- One shared policy gates every customer JWT issuance path.

## Resolution

Rebuilt both social entry points (`socialLoginOrRegister()`, `socialCallbackLogin()`)
around one shared `completeSocialAuth()` in `Modules\Auth\App\Services\User\AuthService`:
(1) resolves a trusted storefront tenant via `App\Services\Tenancy\StorefrontTenantResolver`
(header/subdomain, never body input); (2) resolves by an already-linked
`(provider, provider_id)` identity first, scoped to that tenant
(`UserRepository::findByProviderIdentity()`); (3) otherwise requires a
non-empty provider email and matches only an exact, tenant-scoped email
(`findByEmailAndTenant()`) — a null/empty email is now rejected outright
(422) rather than ever reaching a lookup; (4) creates a new tenant-owned user
with all required ownership fields when no match exists; (5) applies
`assertSocialUserEligible()` — the same blocked/deleted/active policy as
password login — before a token is ever issued. Resolution + creation +
provider linkage run inside one `DB::transaction()`.
