# Platform Multitenancy Architecture

> **Status**: Draft
> **Phase**: 0
> **Feature ID**: 001

## Overview

The platform hosts multiple independent businesses (tenants) on a single shared database. Every tenant operates its own storefront, manages its own catalog, customers, and orders — completely isolated from every other tenant. This architecture enables the platform to scale efficiently while giving each tenant a private, fully functional e-commerce environment. Tenants access the platform through subdomains, custom domains, or API headers.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Manage all tenants, provision new tenants, view cross-tenant data |
| Tenant Admin | auth:tenant-admin | Operate their own store — no access to other tenants |
| Vendor Admin | auth:vendor | Access their vendor data on approved tenants only |
| Customer | auth:api | Shop within a single tenant's store |

## User Stories

- As a **Platform Admin**, I want to provision a new tenant so that the business can immediately start configuring their store.
- As a **Platform Admin**, I want to suspend a tenant so that all access to that tenant is blocked immediately.
- As a **Tenant Admin**, I want my data to be completely invisible to other tenants so that my business information stays private.
- As a **Vendor Admin**, I want to specify which tenant workspace I am working in so that my actions are correctly scoped to that tenant.
- As a **Customer**, I want my account and order history to be private to the store I shopped at so that my data is never exposed to other businesses.

## Functional Requirements

### Tenant Resolution

**REQ-001-001**: Every request to a tenant-scoped endpoint must identify the active tenant before any business logic executes.
- Acceptance: A request arriving with an unrecognizable or missing tenant identifier receives a 404 response, not a 401 or 403.

**REQ-001-002**: The system resolves the active tenant using the following priority order: (1) authenticated tenant admin's own tenant, (2) vendor admin's requested tenant validated against the approved vendor relationship, (3) subdomain match, (4) custom domain match, (5) API header `X-Tenant-ID`, (6) route prefix with tenant code.
- Acceptance: A storefront accessed via `acme.platform.com` always loads Acme's data; the same API call with header `X-Tenant-ID: 99` loads tenant 99's data when no subdomain is present.

**REQ-001-003**: The tenant identifier is never accepted from the request body for any business operation.
- Acceptance: Submitting `tenant_id` in a POST body has no effect — the system always uses the tenant resolved from domain, header, or authenticated session.

### Tenant Isolation

**REQ-001-004**: Every tenant-owned record carries a `tenant_id` field that is automatically applied as a filter on all data queries within a tenant session.
- Acceptance: A tenant admin browsing their order list sees only their own orders; no orders from other tenants ever appear, even if IDs are guessed in the URL.

**REQ-001-005**: When a resource from another tenant is requested, the system returns a 404 response.
- Acceptance: A tenant admin requesting order ID 500 that belongs to another tenant receives "not found," not "access denied."

**REQ-001-006**: Unique identifiers such as slugs, SKUs, and coupon codes are unique per tenant, not globally.
- Acceptance: Tenant A and Tenant B can both have a product slug `red-shoes` without conflict; neither can see or affect the other's record.

### Vendor Dual-Scoping

**REQ-001-007**: Vendors are global organizations not owned by any single tenant. A vendor's relationship to a tenant exists in a dedicated pivot record that holds the approval status and commission rate for that specific pairing.
- Acceptance: A vendor approved on Tenant A but not Tenant B can log into Tenant A's workspace and manage products there; any attempt to access Tenant B's workspace is rejected.

**REQ-001-008**: Every action performed by a Vendor Admin is validated against both the vendor's identity and the currently active tenant's approval status.
- Acceptance: If a tenant suspends a vendor, that vendor admin can no longer perform any actions on that tenant's workspace — even with a valid session token.

**REQ-001-009**: A Vendor Admin can hold simultaneous active sessions on multiple approved tenants.
- Acceptance: A vendor admin logs into Tenant A and Tenant B in separate browser tabs and manages products on each without interference.

### Tenant Provisioning

**REQ-001-010**: A Platform Admin can create a new tenant, which immediately provisions the tenant's default settings, a default tax class, and default storefront pages.
- Acceptance: After a Platform Admin creates "Acme Store," a Tenant Admin for Acme can log in and access their settings, storefront, and catalog sections without manual setup.

**REQ-001-011**: A Platform Admin can suspend a tenant, which immediately blocks all Tenant Admin and customer API access for that tenant.
- Acceptance: When a tenant is suspended, any active Tenant Admin or customer session for that tenant receives an appropriate error response; Platform Admin access is unaffected.

### Commerce Settings

**REQ-001-012**: Each tenant configures their own commerce behavior: currency, timezone, tax mode, payment gateway, guest checkout toggle, low-stock threshold, and marketplace mode.
- Acceptance: Tenant A configured with USD and Tenant B configured with EGP both display prices in their respective currencies; changing one tenant's currency does not affect the other.

## Success Criteria

- A Platform Admin can create a new tenant and the tenant is immediately operational without manual database intervention.
- A Tenant Admin can only see and modify data belonging to their tenant, verified by attempting to access another tenant's resources by ID.
- A suspended tenant's storefront returns an error for all customer and tenant admin requests within 30 seconds of suspension.
- Vendor Admins can work across multiple tenant workspaces simultaneously without data leaking between workspaces.

## Tenant Isolation Rules

- Every tenant-owned table carries a `tenant_id` column; automatic query scoping is applied to all queries once the active tenant is resolved.
- The `tenant_id` is derived exclusively from the resolved tenant context (set by the initialization middleware), never from request body parameters.
- Cross-tenant data access is available only to Platform Admins who explicitly bypass the tenant scope.
- Requesting a resource from another tenant returns 404, not 403, to prevent tenant existence enumeration.
- Vendor data queries are always dual-scoped: vendor identity AND currently active tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Tenant | A business using the platform | No (global record) |
| TenantDomain | Domain/subdomain mappings for tenant resolution | No (resolution table) |
| TenantSettings | Per-tenant commerce configuration | Yes |
| Vendor | A global seller organization | No (global record) |
| TenantVendor | Approval relationship between a vendor and a tenant | Yes (pivot) |

## Edge Cases

- When no tenant resolves on a tenant-scoped route, the system returns 404.
- A vendor admin logging in must specify a tenant; login is rejected if the vendor is not approved on that tenant.
- Global lookup tables (countries, states, cities, colors, tags) intentionally omit `tenant_id` and are shared across all tenants.
- Platform Admin queries that legitimately need cross-tenant access must explicitly bypass the tenant scope.

## Assumptions

- The `stancl/tenancy` package (v3) provides the tenant model, automatic model scoping, and tenant initialization middleware. The project runs in single-database mode with no per-tenant database switching.
- Tenant resolution from subdomain takes precedence over the `X-Tenant-ID` header only when both are present and the authenticated actor is not a tenant admin or vendor admin.
- Maximum supported nesting for organizational tenant structures is flat (no tenant-of-tenants hierarchy).
- A tenant code is assigned at provisioning and never changes; it is used in order numbers and other tenant-scoped identifiers.

## Dependencies

- **Requires**: Core infrastructure (database, cache, queue), Area module (geographic reference data)
- **Enables**: All other specs (002 through 016) — every feature depends on the multitenancy foundation

## Out of Scope

- Database-per-tenant or schema-per-tenant isolation models
- Tenant hierarchy (sub-tenants)
- Self-service tenant sign-up (assumed to be Platform Admin provisioned)
