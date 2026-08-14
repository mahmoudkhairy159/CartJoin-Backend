# [DOC] Tenant documentation mixes pre-adoption and canonical tenancy mechanisms

**Module:** Tenant
**Category:** doc
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `documentation/modules/tenant.md:433-474`
- `documentation/workflows/tenant-management.md:5-15`
- `documentation/workflows/tenant-management.md:91-111`
- `documentation/api-reference.md:627-630`

**Related code:**
- `app/Http/Middleware/InitializeCurrentTenant.php`
- `app/Services/Tenancy/StorefrontTenantResolver.php`
- `Modules/Tenant/App/Http/Requests/User/TenantBranch/ScopedByTenantRequest.php`
- `Modules/Tenant/routes/user-api.php`

**Related documentation:**
- `documentation/architecture.md`
- `documentation/multitenancy.md`
- `documentation/postman/User APIs.postman_collection.json`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — source of the now-superseded manual/query-selector text
- `specs/077-stancl-tenancy-adoption/spec.md`

## Description

Tenant documentation contains mutually exclusive claims about the live tenancy mechanism and API. The module doc says stancl is absent, global scope does not exist, resolution is guard-only, and branches use query parameters. The workflow begins with canonical `TenantStatusPolicy` but ends by denying global scoping and documenting the old flow. API/Postman still include removed branch routes and public semantics that do not match the controller.

## Evidence

- Live code contains registered context middleware, stancl config/provider, scoped models, and a context-only branch FormRequest.
- `tenant.md` still labels the old guard/query mechanism "actual".
- Workflow documents `/api/tenant/v1/tenants/suspension-state`; live route is `/api/tenant/v1/me/suspension-state`.
- Workflow documents an `is_main` branch even though Tenant branch schema has no such column.
- API reference/Postman list removed `/tenant-branches/tenant/{tenantId}` routes.

## Expected behavior

Documentation describes one versioned, code-verified mechanism and matches route/auth/request/resource behavior. Historical spec decisions are clearly marked superseded.

## Actual behavior

Security-sensitive guidance switches between old and new resolution models within the same document set.

## Why it matters

Maintainers and API consumers can implement unsafe selectors, test the wrong authorization contract, or conclude that an isolation layer is absent/present incorrectly. This directly contributed to the broken public branch integration.

## Root cause

Feature 077 updated infrastructure and isolated snippets without completing its documentation/API collection convergence requirement.

## Reproduction / Failure scenario

1. Follow `tenant.md` and send `tenant_id` as a query parameter.
2. Live FormRequest ignores it and reads canonical context.
3. Follow API reference and call the removed `/tenant-branches/tenant/{tenantId}` path; it returns 404.
4. Follow the public/no-token note; controller authentication returns 401.

## Suggested direction

Reconcile tenant module, workflow, API reference, and Postman from the live canonical contract after resolving BUG-001. Remove obsolete routes/fields and explicitly describe the feature-switch rollout behavior.

## Tests required

- Route-to-Postman verification covers all Tenant routes.
- Documentation examples are exercised as contract tests where practical.
- A check prevents removed route names from remaining in generated collections.

## Dependencies / Related findings

- [BUG-001](BUG-001-storefront-branch-browsing-broken-by-context-migration.md)

## Recommendation

Fix before production — tenancy documentation is a security control and currently teaches contradictory request behavior.

## Acceptance criteria

- Tenant docs describe only the live canonical context and defense-in-depth model.
- Suspension URL, branch capabilities, auth rules, selectors, resource fields, API reference, and Postman match code.
- Superseded 027 decisions are labeled historical.

## Resolution

Reconciled all three affected docs against the live `InitializeCurrentTenant`
/ `TenantContext` / `StorefrontTenantResolver` mechanism (fixed alongside
[BUG-001](BUG-001-storefront-branch-browsing-broken-by-context-migration.md)):

- `documentation/modules/tenant.md`: replaced the "guard-based, no
  `stancl/tenancy`" description with the canonical per-surface resolution
  list (tenant-api/vendor-api/user-api/admin-api + guest storefront), the
  `tenancy.enabled` emergency-rollback switch, and the
  `BelongsToCurrentTenant` + Repository defence-in-depth model. The customer
  branch-browsing section no longer documents a `tenant_id`/`code` query
  selector or the removed `/tenant-branches/tenant/{tenantId}` route. The
  old guard-only text is retained as explicitly labeled historical context
  for the superseded `027-tenant-audit` decisions.
- `documentation/workflows/tenant-management.md`: fixed the suspension-state
  URL (`/api/tenant/v1/me/suspension-state`, not
  `/api/tenant/v1/tenants/suspension-state`), removed the nonexistent
  `is_main` branch claim, and replaced the `ResolvesTenantContext`-trait
  "Multi-Tenant Data Flow" diagram/description with the canonical mechanism.
- `documentation/api-reference.md`: removed the dead
  `/tenant-branches/tenant/{tenantId}` route from the Storefront/Catalog
  block and added a note on the canonical resolution/404 contract.

**Not done in this pass** (flagged as follow-up, requires running a build
script this pass did not execute): regenerating
`documentation/postman/User APIs.postman_collection.json` via
`documentation/postman/_build_user.cjs` so the collection drops the removed
route and reflects the no-auth-required contract. A route-to-Postman
verification check was not added.

