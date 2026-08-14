# [TENANCY] Tenant-scoped identities use tenant-agnostic login

**Module:** User
**Category:** tenancy
**Severity:** high
**Priority:** P1
**Status:** partially fixed
**Confidence:** high

**Location(s):**
- `Modules/User/Database/migrations/2026_08_10_000400_scope_user_identity_uniques_to_tenant.php:11-23`
- `Modules/User/App/Repositories/UserRepository.php:116-122`
- `Modules/Auth/App/Http/Requests/User/LoginRequest.php:12-29`
- `Modules/Auth/App/Services/User/AuthService.php:41-75`

**Related code:**
- `Modules/Auth/App/Providers/RouteServiceProvider.php:87-95`
- `Modules/User/App/Http/Requests/Tenant/User/StoreUserRequest.php:16-28`

**Related documentation:**
- `documentation/workflows/customer-management.md:5-17`
- `documentation/modules/user.md:313-318`

**Related specs:**
- `specs/029-user-audit/spec.md` — records the superseded global-identity decision
- `specs/077-stancl-tenancy-adoption/spec.md`

## Description

The latest schema deliberately permits the same username, email, phone, or normalized phone in different tenants. Login still accepts only identity/password, runs before tenant context is initialized, and calls `findByIdentity()` without a tenant predicate or deterministic ordering. The authentication credential query is likewise built from email or phone alone.

## Evidence

- The migration drops four global unique indexes and replaces each with a `(tenant_id, identity)` unique index.
- Tenant CRUD validation also scopes identity uniqueness to the current tenant.
- `LoginRequest` has no trusted storefront/tenant discriminator.
- `findByIdentity()` ORs the four identity columns and returns the first global match.
- The workflow says identity/password must be verified “for this tenant,” while the module document still claims global uniqueness, proving unresolved design drift.

## Expected behavior

Authentication resolves the tenant from trusted storefront context and selects exactly one identity inside that tenant, or the platform retains truly global customer identity with schema and ownership modeled consistently.

## Actual behavior

Once two tenants reuse an identity, the caller cannot select the intended account; lookup, lockout counters, status checks, and JWT credential resolution operate on an unordered global match.

## Why it matters

Customers can be denied login, failure counters can be applied to another tenant's account, and matching credentials can yield a session for the wrong tenant record. This is module-specific tenant-identity fallout that automatic query scoping alone does not define for an intentionally unscoped login route.

## Root cause

The identity-uniqueness migration changed the account model without changing the unauthenticated identity-resolution contract.

## Reproduction / Failure scenario

1. Create tenant A user U-A and tenant B user U-B with the same email, which the composite indexes allow.
2. Submit that email to the unscoped customer login endpoint.
3. `findByIdentity()` returns whichever global row the database produces first.
4. Status/lockout handling and the JWT attempt cannot reliably target the account for the storefront the customer is visiting.

## Suggested direction

Make a single product decision about platform-global versus tenant-local customer identity. For tenant-local identity, derive tenant context from the trusted storefront host/header, require it in repository and auth-provider credential queries, and preserve 404/non-enumerating behavior. Reconcile docs, imports, registration, reset, social login, and OTP lookup with the same decision.

## Tests required

- Two tenants may hold the same identity without ambiguous login.
- Login in tenant A can never mutate counters or issue a JWT for tenant B's row.
- Wrong-tenant identity attempts remain non-enumerating.
- Email, phone, username, reset, OTP, and social flows use the same identity scope.

## Affected modules

- Auth, Tenant, Cart, Order, Wishlist, Wallet, and every user-guard surface.

## Dependencies / Related findings

- [BUG-002](BUG-002-import-override-and-per-tenant-duplicates-are-rejected.md)

## Recommendation

Fix before production — customer authentication is not well-defined under the live uniqueness model.

## Acceptance criteria

- The identity scope is explicit and consistent in schema, documentation, and every authentication/recovery path.
- Login selects one account deterministically within trusted tenant context.
- No cross-tenant account state is read or mutated during login.
- Regression tests cover duplicate identities across tenants.

## Review status update

Partially fixed on 2026-08-14 (per product decision: tenant-local identity, matching the live composite-unique schema — no revert). `UserRepository::findByIdentity()` now accepts an optional `$tenantId` and scopes the email/username/phone/normalized_phone lookup to it. `Modules\Auth\App\Services\User\AuthService::login()` resolves the trusted storefront tenant via `StorefrontTenantResolver::resolveTenant()` *before* any identity lookup (an unresolvable tenant fails the same way an unknown identity does), passes that tenant into `findByIdentity()`, and includes `tenant_id` in the `Auth::attempt()` credential array so the underlying guard query is also tenant-scoped — closing the login/lockout/JWT-selection ambiguity described above. Import uniqueness/lookup was also scoped as part of [BUG-002](BUG-002-import-override-and-per-tenant-duplicates-are-rejected.md).

**Not fully closed:** the OTP-based password-reset/forgot-password lookups in `Modules\Auth\App\Services\User\PasswordResetService` (`resolveUserByIdentity()`, `resetPassword()`, `verifyOtp()`) and social-login's non-provider-linked email fallback still resolve by email/phone without an explicit tenant predicate ahead of the already-tenant-scoped `findByProviderIdentity()`/`findByEmailAndTenant()` paths added for SEC-002 — self-service registration is not present in this codebase so was not a factor. A follow-up should scope those OTP flows through the same `StorefrontTenantResolver` before this finding is fully closed per the "email, phone, username, reset, OTP" acceptance-criteria bullet.
