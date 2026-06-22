# Auth Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: Cross-cutting authentication across `Admin`, `Tenant`, `User`, and `Vendor`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P0 - required before commerce workflows

## Responsibility

Defines the authentication model for every actor in the marketplace. The current codebase distributes auth across active modules, but the architecture reference treats Auth as a cross-cutting capability that standardizes login, logout, token issuance, OTP, password reset, rate limiting, and guard-specific session context.

## Guard Model

| Actor | Guard | Provider | Tenant Context |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `admins` | None by default; explicit tenant selected for moderation |
| Tenant Admin | `auth:tenant-api` | `tenant_admins` | Derived from authenticated tenant admin |
| Vendor Admin | `auth:vendor-api` | `vendor_admins` | Required `tenant_id`, validated through `tenant_vendors` |
| User | `auth:user-api` | `users` | Resolved from storefront domain/header and User session |
| Public Visitor | none | none | Resolved storefront tenant only |

## Business Rules

- Vendor admins never authenticate through User or tenant-admin guards.
- Vendor login requires tenant workspace selection and approval validation before token issuance.
- Tokens must carry enough metadata to bind vendor sessions to a tenant workspace.
- Auth endpoints are rate-limited per IP, credential identifier, tenant, and guard.
- Password reset and OTP tables remain separated per actor type to avoid cross-guard account confusion.

## Security Controls

- Use revocable tokens and short session lifetimes for privileged guards.
- Store OTP values hashed, not plaintext.
- Normalize email and phone identifiers before lookup.
- Return generic auth errors to avoid account enumeration.
- Emit audit events for login, logout, password reset, failed MFA, and tenant switching.

## TODOs

- [ ] Document `vendor-api.php` route registration for the `auth:vendor-api` guard.
- [ ] Add `ResolveVendorTenantMiddleware` before any vendor service call.
- [ ] Add guard-specific rate limiters and lockout telemetry.
- [ ] Add auth smoke tests for every guard and tenant-isolation path.
