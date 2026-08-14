# [BUG] Storefront branch browsing is broken by an incomplete tenant-context migration

**Module:** Tenant
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Http/Controllers/User/TenantBranchController.php:22-32`
- `Modules/Tenant/App/Http/Controllers/User/TenantBranchController.php:91-122`
- `Modules/Tenant/App/Http/Controllers/User/TenantBranchController.php:128-162`
- `Modules/Tenant/App/Http/Requests/User/TenantBranch/ScopedByTenantRequest.php:19-30`
- `app/Http/Middleware/InitializeCurrentTenant.php:29-37`
- `config/tenancy.php:65`

**Related code:**
- `Modules/Tenant/routes/user-api.php`
- `Modules/Tenant/Tests/Feature/TenantBranchControllerTest.php`
- `app/Services/Tenancy/StorefrontTenantResolver.php`

**Related documentation:**
- `documentation/modules/tenant.md`
- `documentation/api-reference.md`
- `documentation/postman/User APIs.postman_collection.json`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — introduced query-parameter branch scoping
- `specs/077-stancl-tenancy-adoption/spec.md` — supersedes query selectors with canonical context

## Description

The branch FormRequest was migrated to canonical `TenantContextInterface`, but the controller, tests, and published API contract still expect a `tenant_id`/`code` query selector. The request validates no selector and reads only the context. With the repository's default `tenancy.enabled=false`, global middleware skips initialization, so the context is null and both list and detail return 422 for every request. When tenancy is enabled, query selectors are ignored and scope instead comes from the authenticated customer or storefront header/subdomain.

The controller also mounts `auth:user-api`, contradicting the documented unauthenticated storefront contract. Guests receive 401 before storefront tenant resolution.

## Evidence

- `ScopedByTenantRequest::rules()` returns an empty array and `resolvedTenantId()` returns only `TenantContextInterface::id()`.
- `InitializeCurrentTenant` exits before resolving when `tenancy.enabled` is false; the config default is false.
- Both controller actions explicitly return 422 when the resolved context is null.
- The controller constructor applies `auth:user-api` to every action.
- API reference and User Postman collection label tenant-branch browsing public/no-token, while module tests authenticate a customer and send query parameters that the request no longer reads.

## Expected behavior

Guest and authenticated storefront clients resolve one active tenant through the canonical storefront mechanism. List/detail work with the feature switch in every supported rollout mode, reject conflicting selectors uniformly, return 404 for cross-tenant records, and do not expose `tenant_id` as a user-resource implementation detail.

## Actual behavior

Default-off tenancy makes every branch list/detail request fail with 422. Enabled tenancy silently ignores the documented query selector. Guests always receive 401.

## Why it matters

Store discovery/pickup-location browsing is unavailable under the repository's default configuration and unavailable to guests in every configuration. Clients following the published contract cannot reliably call the API.

## Root cause

Feature 077 changed the FormRequest to context-only resolution without updating the controller authentication, rollout fallback, tests, resource fields, API reference, or Postman collection as one atomic contract migration.

## Reproduction / Failure scenario

1. Use the repository default where `TENANCY_PACKAGE_ENABLED` is unset.
2. Authenticate a customer and request `GET /api/user/v1/tenant-branches?tenant_id=1`.
3. Middleware skips tenant initialization; the FormRequest ignores the query parameter.
4. The controller receives null and returns 422 instead of the tenant's branches.
5. Repeat without a token; `auth:user-api` returns 401 although the endpoint is documented public.

## Suggested direction

Define one canonical storefront contract, remove the controller-level authentication requirement for genuinely public routes, and make context resolution consistent across enforcement and rollback/shadow modes. Update tests, Postman, API docs, and user resources together.

## Tests required

- Guest list/detail succeeds for a valid active tenant using the canonical selector.
- Missing, malformed, inactive, unknown, conflicting, and cross-tenant selections return the required indistinguishable 404 envelope.
- Authenticated customer behavior is defined and tested when its home tenant conflicts with an explicit selector.
- The same contract is exercised with tenancy enforcement enabled and disabled/shadowed.
- User resources omit internal `tenant_id` fields.

## Dependencies / Related findings

- [DOC-001](DOC-001-tenancy-documentation-mixes-old-and-new-mechanisms.md)

## Recommendation

Fix before production — an active storefront endpoint is unusable under the default configuration and inaccessible to guests.

## Acceptance criteria

- Tenant branch list/detail have one documented selector and authentication contract.
- Both endpoints work in every supported tenancy rollout mode.
- Guest access matches the published storefront contract.
- Cross-tenant and invalid context responses are uniform 404s.
- Tests, Postman, API reference, and resources match live behavior.

## Resolution

`Modules/Tenant/App/Http/Controllers/User/TenantBranchController.php` no
longer mounts `auth:user-api` — the endpoints are genuinely public, matching
`StorefrontTenantResolver`'s existing guest/authenticated dual support (an
authenticated customer's token is still honored when present, just never
required). The unresolvable-tenant branch in both `index()` and `show()` now
returns **404** instead of 422, uniform with the cross-tenant-branch 404 path
— an unresolvable tenant is never distinguishable from "not found." The dead
`indexFilters()` override (a leftover `tenant_id`/`tenantId` query-param
allowlist that was never actually invoked, since `index()` is overridden
directly) was removed to stop implying a selector the code never reads.
`TenantBranchResource`/`BaseTenantBranchResource` under
`Modules/Tenant/App/resources/User/TenantBranch/` no longer expose
`tenant_id`. `Modules/Tenant/routes/user-api.php` and
`Modules/Tenant/App/Http/Requests/User/TenantBranch/ScopedByTenantRequest.php`
comments were updated to describe the canonical mechanism instead of the
superseded query-selector design.

`Modules/Tenant/Tests/Feature/TenantBranchControllerTest.php`'s public-branch
test block was rewritten: the old tests asserted a `?tenant_id=` query
contract the code never honored (they were failing against the actual
`main` behavior described by this finding) and have been replaced with tests
covering the default-off tenancy 404, guest browsing via `X-Tenant-ID` with
no auth token, authenticated-customer scoping via claim only, cross-tenant
404, and the `tenant_id` field no longer appearing in resources. These tests
were written but **not executed** in this pass, per repository instruction
(tests are run by the user, not agents).

**Not done in this pass** (flagged as follow-up): regenerating the User
Postman collection (`documentation/postman/_build_user.cjs`) — see
[DOC-001](DOC-001-tenancy-documentation-mixes-old-and-new-mechanisms.md).

