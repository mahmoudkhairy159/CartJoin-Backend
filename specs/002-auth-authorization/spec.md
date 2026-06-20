# Authentication & Authorization

> **Status**: Draft
> **Phase**: 1
> **Feature ID**: 002

## Overview

The platform operates four completely separate authentication guards — one per actor type. Each guard issues its own tokens, enforces its own permission model, and routes actors to their appropriate data scope. Role-Based Access Control (RBAC) governs Platform Admins, Tenant Admins, and Vendor Admins, while Customers rely on ownership-based authorization. All password reset and logout flows are guard-specific.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Authenticate with platform-wide RBAC permissions |
| Tenant Admin | auth:tenant-admin | Authenticate scoped to their tenant with tenant RBAC |
| Vendor Admin | auth:vendor | Authenticate with tenant workspace selection and vendor RBAC |
| Customer | auth:api | Authenticate scoped to a tenant with ownership-based access |

## User Stories

- As a **Platform Admin**, I want to log in with my email and password so that I can manage the platform.
- As a **Tenant Admin**, I want to log in to my specific store so that I only see my store's data.
- As a **Vendor Admin**, I want to log in and specify which tenant workspace I am entering so that my actions are correctly scoped.
- As a **Vendor Admin**, I want to switch between my approved tenant workspaces without logging out so that I can manage multiple stores efficiently.
- As a **Customer**, I want to create an account and log in to the store so that I can track my orders.
- As a **Platform Admin**, I want to assign roles and permissions to other admins so that each admin can only perform their authorized tasks.
- As a **Tenant Admin**, I want to assign roles with specific permissions to my staff so that each staff member can only access what they need.

## Functional Requirements

### Platform Admin Authentication

**REQ-002-001**: Platform Admins log in using an email address and password. A successful login issues a session token valid only for platform admin routes.
- Acceptance: A Platform Admin logs in and can access the admin dashboard; using the same token on a tenant-admin route is rejected.

**REQ-002-002**: Platform Admin accounts support optional two-factor authentication via a one-time code sent to the admin's registered contact.
- Acceptance: A Platform Admin with 2FA enabled must enter the correct code after entering their password before a token is issued; an incorrect code blocks login.

**REQ-002-003**: Platform Admins can request a password reset via email. The reset link expires after a configurable window.
- Acceptance: An admin who clicks a reset link more than 60 minutes after it was issued receives a "link expired" message and must request a new one.

### Tenant Admin Authentication

**REQ-002-004**: Tenant Admins log in using an email address and password. The tenant context must be resolved before authentication, and the login query is scoped to that tenant.
- Acceptance: Two tenant admins at different tenants can share the same email address; each can only log into their own tenant.

**REQ-002-005**: A successful Tenant Admin login issues a token implicitly bound to their tenant. The token cannot be used to access another tenant's data.
- Acceptance: A Tenant Admin token used with a request to another tenant's resource returns 404.

**REQ-002-006**: Tenant Admins can request a password reset via email scoped to their tenant context.
- Acceptance: A Tenant Admin reset email is only valid when the reset request originates from the same tenant context as the account.

### Vendor Admin Authentication

**REQ-002-007**: Vendor Admin login is a two-step process: (1) credentials are verified against the vendor admin account, then (2) the requested tenant workspace is verified as an approved relationship for that vendor.
- Acceptance: A Vendor Admin with valid credentials but requesting an unapproved tenant receives a login rejection specific to the workspace not being available.

**REQ-002-008**: A Vendor Admin can switch their active tenant workspace by requesting a new token for a different approved tenant without logging out of other workspaces.
- Acceptance: A Vendor Admin can view their list of approved tenants, select a different one, and receive a new token scoped to that tenant while their first token remains valid.

**REQ-002-009**: Every request from a Vendor Admin validates that their vendor is still approved on the current tenant, not just at login time.
- Acceptance: If a tenant admin suspends a vendor after the vendor admin has already logged in, the next request from that vendor admin session is rejected.

### Customer Authentication

**REQ-002-010**: Customers register and log in using an email address and password. The tenant context is resolved before authentication, scoping the query to that tenant's customer records.
- Acceptance: A customer registered on Store A cannot log into Store B even if they use the same email and password.

**REQ-002-011**: Customers can log in using supported social identity providers. The resulting account is linked to the customer's tenant-scoped profile.
- Acceptance: A customer who logs in via a social provider for the first time has an account created automatically under the current tenant.

**REQ-002-012**: Customers can request a password reset via email, scoped to the tenant they are accessing.
- Acceptance: A customer reset link sent from Store A's domain is only valid for the Store A customer account.

### Token Management & Logout

**REQ-002-013**: All actors can log out by invalidating their current token. Logging out does not affect other active tokens for the same actor on other devices or tenant workspaces.
- Acceptance: A Vendor Admin who logs out of Tenant A's workspace retains their active session on Tenant B's workspace.

**REQ-002-014**: All actors can log out from all active sessions simultaneously.
- Acceptance: A Platform Admin selecting "log out of all devices" causes all subsequent requests with their previously issued tokens to be rejected.

### Platform Admin RBAC

**REQ-002-015**: Platform Admins are assigned roles containing named permission keys. Each protected platform action requires the actor to hold the corresponding permission key.
- Acceptance: A Platform Admin with the "tenants.view" permission but not "tenants.suspend" can view tenants but receives a rejection when attempting to suspend one.

**REQ-002-016**: A super-admin role bypasses all permission checks and has access to every platform action.
- Acceptance: A super-admin can perform any platform action without being explicitly granted each permission.

**REQ-002-017**: A Platform Admin cannot grant another admin permissions they do not themselves hold.
- Acceptance: A Platform Admin without "vendors.suspend" permission cannot assign that permission to any role they manage.

### Tenant Admin RBAC

**REQ-002-018**: Tenant Admins are assigned tenant-scoped roles containing named permission keys. A Tenant Owner bypasses all tenant permission checks.
- Acceptance: A Tenant Admin staff member without "orders.export" permission receives a rejection when trying to export orders; the Tenant Owner can always export.

**REQ-002-019**: A Tenant Admin cannot grant another tenant admin permissions they do not themselves hold.
- Acceptance: A staff member with limited permissions cannot elevate another staff member's permissions beyond their own level.

### Vendor Admin RBAC

**REQ-002-020**: Vendor Admins are assigned vendor-scoped roles. A Vendor Owner has full access within their vendor organization across all approved tenants.
- Acceptance: A Vendor Owner can manage all products, orders, and team members for their vendor. A vendor staff member with only "vendor.orders.view" can view orders but not create products.

**REQ-002-021**: Vendor Admin authorization checks always include both vendor ownership and current tenant approval.
- Acceptance: A Vendor Admin with product management permissions on one tenant cannot use those permissions to manage products on a tenant where their vendor is not approved.

### Customer Ownership Authorization

**REQ-002-022**: Customers have no roles or permissions. Authorization is based entirely on ownership: a customer can only access records that belong to them within the current tenant.
- Acceptance: A customer requesting another customer's order by ID receives 404, not 403.

### ACL Key Conventions

**REQ-002-023**: Permission keys follow a consistent dot-notation format: `{module}.{resource}.{action}` (for example, `catalog.products.publish`, `vendor.orders.fulfill`).
- Acceptance: Any developer looking at a permission key can identify which module, resource, and action it governs without additional documentation.

### Rate Limiting

**REQ-002-024**: Login endpoints are rate-limited to prevent brute force attacks. Exceeding the limit results in a temporary lockout.
- Acceptance: After five failed login attempts within one minute, further attempts from the same source are blocked for a period and the actor is informed to wait.

## Success Criteria

- Each of the four guards issues tokens usable only on their designated route surface.
- A Vendor Admin token for Tenant A is rejected when presented on Tenant B's routes.
- A customer from one tenant cannot access any resource of another tenant.
- A Tenant Admin staff member with restricted permissions is blocked from performing actions outside their role, while the Tenant Owner is never blocked.
- Password reset flows for all four guards work end-to-end using guard-appropriate email templates.

## Tenant Isolation Rules

- Tenant Admin authentication queries are scoped to the resolved tenant's admin records.
- Customer authentication queries are scoped to the resolved tenant's user records.
- Vendor Admin authentication validates the vendor-tenant relationship after verifying credentials.
- Tokens issued for one tenant context cannot access data on another tenant.
- Cross-tenant admin access is available only to Platform Admins using the admin guard.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Admin | Platform administrator account | No |
| TenantAdmin | Tenant staff account with RBAC | Yes |
| VendorAdmin | Vendor team member account with vendor RBAC | No (vendor-scoped) |
| User (Customer) | End buyer account | Yes |
| Role | Named collection of permission keys for admin or tenant context | Tenant-scoped for tenant roles |
| VendorRole | Named collection of permission keys for vendor context | Vendor-scoped |

## Edge Cases

- Login errors must never reveal whether an email address exists in the system.
- A vendor admin whose vendor is globally suspended by a Platform Admin loses access to all tenant workspaces simultaneously.
- Soft-deleted admin, tenant admin, vendor admin, and customer accounts must be excluded from all authentication lookups.
- Social login for a provider already linked to a different account is rejected.

## Assumptions

- Token expiry defaults to 30 days for customers and 8 hours for admin actors; these are configurable per deployment.
- Two-factor authentication for Tenant Admins and Vendor Admins is planned but not required at Phase 1 launch.
- Social login providers configured at the platform level are available to all tenants; individual tenants cannot configure their own OAuth apps in Phase 1.
- Payout credential references stored for vendor financial accounts are encrypted at rest.

## Dependencies

- **Requires**: 001-platform-multitenancy (tenant resolution, TenantScope)
- **Enables**: 003-product-catalog, 004-vendor-marketplace, 005-promotions-content, 006-shopping-cart, 007-orders-inventory, 008-payments-finance, 009-shipping-fulfillment, 010-storefront-discovery, 011-reporting-analytics, 012-reviews-returns, 013-gift-cards-loyalty, 014-advanced-products, 015-multi-currency-i18n, 016-platform-operations

## Out of Scope

- Single sign-on (SSO) enterprise identity provider integration
- Biometric authentication
- Device trust management
- Session recording or behavioral analytics
