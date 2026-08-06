# Core Vendor Surface Hardening

> **Status**: Implemented; post-implementation audit refreshed 2026-08-06
> **Spec Type**: AUDIT of the implemented `062-core-vendor-surface`
> **Feature ID**: 062
> **Module**: `Modules/Core/`

## Overview

Core already exposes vendor-facing colors, tags, storefront-safe configuration, and presigned uploads. The original July 2026 implementation intentionally deferred tenant-workspace resolution. That assumption is no longer valid: Vendor feature 030 introduced the shared approved-workspace middleware, and the constitution now requires every vendor request to be scoped by authenticated `vendor_id` plus an approved tenant selected through `X-Tenant-ID`.

This refresh preserves the existing Core payloads and platform-wide reference data while closing the route-level dual-scoping gap. It also brings every PHP file introduced specifically for the Core vendor surface into the repository's strict-types convention.

## Clarifications

### Session 2026-08-06

- Q: Do platform-wide Core reads still require an approved vendor workspace? → A: Yes. Workspace authorization applies to every vendor action even when the returned reference rows are global.
- Q: Does this refresh add tenant filters to Color, Tag, or CoreConfig repositories? → A: No. Those entities remain platform-wide; the middleware authorizes the vendor's active marketplace workspace without changing row visibility.
- Q: Are vendor-scoped S3 object keys part of this refresh? → A: No. Presigned uploads retain the existing model-directory key shape; ownership/namespacing remains a separate media-upload concern.

## Actors and Scope

| Actor | Guard | Required workspace | Data visibility |
|---|---|---|---|
| Vendor Admin | `vendor-api` | Positive `X-Tenant-ID` with an approved `tenant_vendors` row for the authenticated vendor | Platform-wide Color, Tag, and allowlisted CoreConfig data; presigned upload capability subject to permission |

## User Scenarios & Testing

### User Story 1 — Use Core reference data in an approved marketplace (P1)

A vendor admin selects an approved tenant workspace and reads colors, tags, and storefront-safe configuration needed to manage listings.

**Independent test**: With a valid JWT, matching approved relationship, `X-Tenant-ID`, and permission, each read succeeds with its existing response shape.

**Acceptance scenarios**:

1. Given an approved workspace and `vendor.colors.show`, color list/show succeeds.
2. Given an approved workspace and `vendor.tags.show`, tag list succeeds.
3. Given an approved workspace and `vendor.configs.show`, config read returns only general and contacts values.
4. Given no header, an invalid header, no relationship, or a non-approved relationship, the same 404 envelope is returned.

### User Story 2 — Generate uploads in an approved marketplace (P1)

A permitted vendor admin generates single or batch presigned uploads while operating in an approved tenant workspace.

**Independent test**: A valid workspace plus `vendor.uploads.generate` succeeds; an invalid workspace returns 404 before the controller action; a missing permission is denied by vendor RBAC.

### User Story 3 — Preserve existing Core clients (P1)

Admin, tenant, and user clients continue to receive the same routes, payloads, and authorization behavior.

**Independent test**: The change is isolated to Core's vendor route provider and vendor-specific test fixtures; no non-vendor route or service contract changes.

## Functional Requirements

**REQ-062-001**: Core MUST continue to expose vendor color list and show routes with `auth:vendor-api` and `vendorPermission:vendor.colors.show`.

**REQ-062-002**: Core MUST continue to expose the vendor tag list with `auth:vendor-api` and `vendorPermission:vendor.tags.show`.

**REQ-062-003**: Core MUST continue to expose only the storefront-safe general and contacts configuration allowlist through the vendor config route.

**REQ-062-004**: Core MUST continue to expose single and batch presigned-upload generation with `vendorPermission:vendor.uploads.generate` and the existing response contract.

**REQ-062-005**: Core MUST keep its grouped `config/vendor_acl.php` catalog registered under `vendor-acl`, with keys matching every vendor route.

**REQ-062-006**: Every Core vendor route MUST require the `vendor-api` guard and its explicit vendor permission.

**REQ-062-007**: Every authenticated Core vendor request MUST pass `ResolveVendorTenantMiddleware`: `tenant_id` comes only from `X-Tenant-ID`, the exact `(vendor_id, tenant_id)` relationship MUST be approved, and all missing/invalid/non-approved cases MUST return the same 404 response.

**REQ-062-008**: Applying workspace authorization MUST NOT tenant-filter Color, Tag, or CoreConfig rows because these entities are platform-wide.

**REQ-062-009**: All PHP files owned by this vendor surface MUST declare strict types.

## Success Criteria

- 100% of registered Core vendor routes include the shared vendor-workspace middleware, vendor authentication, and a matching vendor permission.
- Valid approved-workspace requests retain the previously implemented payloads and status codes.
- Missing, malformed, unapproved, suspended, rejected, or unrelated workspaces are indistinguishable and return 404.
- The vendor config response contains no credential, mobile, terms, or other admin-only settings.
- No admin, tenant, or user Core route is modified.
- Every PHP file added by feature 062 declares `strict_types=1`.

## Key Entities

| Entity | Role in this feature | Tenant-scoped? |
|---|---|---|
| Color | Shared product color/swatch reference | No |
| Tag | Shared taxonomy reference | No |
| CoreConfig | Shared configuration; vendor response is allowlisted | No |
| Vendor Admin | Authenticated actor; supplies `vendor_id` | Vendor-scoped identity |
| TenantVendor | Proves the vendor is approved in the selected tenant workspace | Yes, relationship-scoped |
| Presigned upload | Temporary upload authorization using the existing model-directory key shape | Request is workspace-authorized; object key remains generic |

## Edge Cases

- Unauthenticated requests proceed to `auth:vendor-api` and return 401; workspace middleware does not replace authentication.
- An authenticated request without `X-Tenant-ID`, with a non-positive/non-numeric value, or with no approved relationship returns 404.
- A request body `tenant_id` cannot substitute for the header and is ignored for workspace resolution.
- Platform-wide data remains identical across two different approved tenant workspaces for the same vendor.
- Permission denial occurs only after the workspace has been validated, avoiding tenant relationship disclosure.

## Dependencies and Assumptions

- Uses the application-level `vendorWorkspace` alias for `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`, delivered by feature 030, so Core does not import Vendor directly.
- Reuses the service interfaces and vendor ACL introduced by features 022 and 062.
- No migrations, repositories, service contracts, or API resource shapes change.
- Framework wiring may resolve the Vendor-owned middleware, but base-infrastructure Core retains no PHP class import from Vendor.

## Out of Scope

- Tenant-scoping platform-wide Core reference tables.
- Vendor-specific S3 key namespacing or persisted upload sessions.
- Changes to non-vendor Core routes.
- Changes to the shared middleware's behavior.

## Source of Truth

- `.specify/memory/constitution.md`
- `.specify/memory/{tech-stack,project,product}.md`
- `documentation/modules/core.md`
- `documentation/business-requirements/vendor-admin.md`
- `Modules/Core/` and `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`
- `specs/030-vendor-audit/`
