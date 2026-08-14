# [TENANCY] Tenant-admin authentication is identity-ambiguous

**Module:** Auth
**Category:** tenancy
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Services/Tenant/AuthService.php:33-69`
- `Modules/TenantAdmin/App/Repositories/TenantAdminRepository.php:80-88`
- `Modules/TenantAdmin/Database/migrations/2025_02_13_092951_create_tenant_admin_migration.php:39-48`

**Related code:**
- `Modules/Auth/App/Services/Tenant/PasswordResetService.php`
- `Modules/Auth/App/Http/Requests/Tenant/ForgotPasswordRequest.php:11-15`

**Related documentation:**
- `documentation/workflows/authentication.md:77-97`
- `documentation/multitenancy.md`

**Related specs:**
- `specs/026-auth-audit/spec.md` — incorrectly concluded tenant identity needed no tenant resolution

## Description

TenantAdmin usernames, emails, and phones are unique per tenant, but login and reset resolve email/username globally with `first()` and receive no tenant selector/context. Duplicate legal identities therefore map to whichever row the database returns first.

## Evidence

- The schema enforces `(tenant_id, identity)` composites, not global identity uniqueness.
- `findByIdentity()` has no tenant predicate.
- Login accepts only identity/password and uses the selected row's email for JWT attempt.
- Reset requests/services similarly resolve email without tenant identity.

## Expected behavior

Unauthenticated tenant-admin auth first resolves a trusted tenant workspace (domain/subdomain or validated tenant handle), then performs every identity/OTP operation inside it.

## Actual behavior

Login, lockout counters, OTP issuance, and password reset can target the wrong tenant's staff row.

## Why it matters

Valid credentials may fail, lock another tenant's account, or authenticate the wrong tenant when duplicate identities/passwords coincide—a conditional tenant-isolation failure.

## Root cause

Auth retained globally unique identity assumptions after TenantAdmin adopted per-tenant uniqueness.

## Reproduction / Failure scenario

1. Create the same email in tenants A and B with different passwords.
2. Login using B's password and the shared email.
3. The repository selects A first; B cannot authenticate and A's failure counter changes.
4. With matching/reused passwords, the returned subject belongs to whichever row is first.

## Suggested direction

Define a trusted pre-auth tenant resolver and require all TenantAdmin login/forgot/verify/reset queries to include that tenant ID, while preserving enumeration-safe responses.

## Tests required

- Duplicate identities authenticate/reset only within the resolved tenant.
- Wrong-tenant attempts never mutate another tenant's counters/OTPs.
- Missing or invalid workspace fails without revealing tenant/account existence.

## Affected modules

- TenantAdmin and Tenant.

## Dependencies / Related findings

- `../User/TENANCY-001-tenant-scoped-identities-use-tenant-agnostic-login.md`

## Recommendation

Fix before production — the schema permits states the authentication resolver cannot distinguish.

## Acceptance criteria

- Every TenantAdmin authentication/reset lookup contains trusted tenant scope.
- Cross-tenant duplicate identities are deterministic and isolated.
- No request-body tenant ID is trusted directly.

## Resolution

Added `Modules\Auth\App\Traits\ResolvesTenantAuthContext`, which resolves a
trusted pre-authentication tenant workspace from the `X-Tenant-ID` header
(strict digits) or subdomain — mirroring
`App\Services\Tenancy\StorefrontTenantResolver` — and validates it through
`TenantContextInterface::resolve()` (throws `TenantNotResolvable` → 404 for a
missing/invalid workspace, revealing nothing). `Tenant\AuthService::login()`
and every method in `Tenant\PasswordResetService` now resolve this context
first and pass the tenant id into `TenantAdminRepository::findByIdentity()`
(now requires `int $tenantId`) / the new `findByEmailAndTenant()` method,
both of which apply an explicit `where('tenant_id', $tenantId)` predicate.
`TenantAdminService::generateUniqueUsername()`'s uniqueness check was updated
to the same tenant-scoped signature to keep it compiling against the new
required parameter.
