# Vendor Marketplace

> **Status**: Draft
> **Phase**: 2
> **Feature ID**: 004

## Overview

The vendor marketplace enables the platform to operate as a multi-vendor marketplace where independent seller organizations (vendors) apply to list their products on tenant stores. Vendors exist as global organizations independent of any single tenant. Their relationship to each tenant is managed through an approval workflow, with per-tenant commission rates, catalog ownership, and a dedicated authentication guard for vendor team members. Vendor Admins can switch between multiple approved tenant workspaces within a single session.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Globally manage vendors and their platform-wide status |
| Tenant Admin | auth:tenant-admin | Invite, approve, suspend, and set commission rates for vendors on their tenant |
| Vendor Admin | auth:vendor | Manage their vendor's products, orders, and team within approved tenant workspaces |

## User Stories

- As a **Vendor Admin**, I want to register my company on the platform so that I can apply to sell on tenants.
- As a **Tenant Admin**, I want to review and approve vendor applications so that I control which sellers appear in my store.
- As a **Tenant Admin**, I want to set a commission rate for each vendor relationship so that I earn from every sale they make.
- As a **Vendor Admin**, I want to log in and select which store I am working in so that my actions are scoped to the correct tenant.
- As a **Vendor Admin**, I want to manage my team members and assign them roles so that different people handle products, orders, and payouts.
- As a **Platform Admin**, I want to globally suspend a vendor so that the vendor is immediately removed from all tenant storefronts simultaneously.

## Functional Requirements

### Vendor Onboarding

**REQ-004-001**: A vendor can register their organization on the platform by providing business details, contact information, and supporting documents.
- Acceptance: A vendor submits their registration; the application appears in the Platform Admin's review queue with all submitted details.

**REQ-004-002**: Platform Admins review and approve or reject vendor registrations. An approved vendor can then apply to sell on individual tenants.
- Acceptance: A Platform Admin approves a vendor; the vendor receives a notification and their status changes to "active." A rejected vendor receives a rejection reason.

**REQ-004-003**: An approved vendor can request to join a tenant's marketplace, initiating the tenant-vendor approval workflow.
- Acceptance: An approved vendor applies to join "Acme Store"; the application appears in Acme Store's Tenant Admin panel with the vendor's profile and documents.

### Tenant-Vendor Approval Workflow

**REQ-004-004**: Tenant Admins can view pending vendor applications for their tenant and approve or reject them individually.
- Acceptance: A Tenant Admin opens their vendor management panel, sees a list of pending applications with vendor details, and approves one; the vendor can now log in and manage products on that tenant.

**REQ-004-005**: Tenant Admins can suspend or reactivate their relationship with an approved vendor, which immediately affects vendor access and product visibility on that tenant.
- Acceptance: A Tenant Admin suspends Vendor X; all of Vendor X's products immediately disappear from the tenant's storefront, and Vendor X's admin sessions on that tenant are rejected.

**REQ-004-006**: A Vendor Admin cannot approve, review, or modify their own vendor application on any tenant.
- Acceptance: An attempt by a Vendor Admin to call the approval endpoint for their own vendor returns a rejection regardless of their permissions.

### Commission Rates

**REQ-004-007**: Each tenant-vendor relationship has its own commission rate, which can be set at the default level or overridden at the product category or individual product level.
- Acceptance: A Tenant Admin sets a 15% default commission for Vendor X, overrides it to 10% for the "Electronics" category, and sets 8% for a specific high-volume product. Commission calculations reflect each level's rate correctly.

**REQ-004-008**: Commission rates apply at the time of order confirmation and are calculated from the immutable order item snapshot.
- Acceptance: If a product price changes after an order is placed, the commission is calculated on the price captured in the order, not the current price.

### Vendor Admin Guard and Team Management

**REQ-004-009**: Vendor Admins authenticate using a dedicated guard. Login requires credentials and the target tenant workspace. A token is issued only if the vendor is approved on that tenant.
- Acceptance: A Vendor Admin providing valid credentials but requesting a tenant where their vendor is not approved receives a login failure; requesting an approved tenant issues a working token.

**REQ-004-010**: The Vendor Owner can invite additional team members to their vendor organization and assign them vendor roles with specific permissions.
- Acceptance: A Vendor Owner invites a team member, assigns them the "products manager" role; the team member can create and edit products but cannot access payout information.

**REQ-004-011**: Vendor roles and permissions are scoped to the vendor organization and apply across all approved tenant workspaces.
- Acceptance: A vendor team member with product management permissions can manage products on both Tenant A and Tenant B (where the vendor is approved) without needing separate permission grants per tenant.

### Vendor Workspace Switching

**REQ-004-012**: A Vendor Admin can view a list of all tenants where their vendor is currently approved.
- Acceptance: Calling the "my tenants" endpoint returns a list showing each approved tenant's name, status, and the vendor's current commission rate on that tenant.

**REQ-004-013**: A Vendor Admin can switch to a different approved tenant workspace and receive a new token for that context without logging out of other active workspaces.
- Acceptance: A Vendor Admin working on Tenant A calls the switch-tenant endpoint for Tenant B; they receive a new Tenant B token and continue with their Tenant A session unchanged.

### Vendor Catalog Ownership

**REQ-004-014**: Products created by a Vendor Admin are attributed to their vendor and are visible on the tenant's storefront only when the vendor is approved and the product is active and published.
- Acceptance: A Vendor Admin's products disappear from the storefront immediately when the tenant suspends the vendor, and reappear when the vendor is reactivated.

**REQ-004-015**: Vendor Admins can only view and modify products belonging to their own vendor within the current tenant. They cannot access another vendor's products even on the same tenant.
- Acceptance: A Vendor Admin on Tenant A requesting a product ID that belongs to another vendor on the same tenant receives 404.

### Payout Configuration

**REQ-004-016**: Each tenant-vendor relationship can have its own payout account configuration, separate from the vendor's payout settings on other tenants.
- Acceptance: Vendor X configures a local bank account for payouts on Tenant A and a different payment account for Tenant B; settlements for each tenant are directed to the respective account.

### Platform-Level Vendor Control

**REQ-004-017**: A Platform Admin can globally suspend a vendor, immediately removing the vendor's products from all tenant storefronts and blocking all vendor admin sessions across all tenants.
- Acceptance: A Platform Admin globally suspends Vendor Y; within 30 seconds, Vendor Y's products disappear from every tenant storefront and all Vendor Y admin sessions receive authentication failures.

## Success Criteria

- A vendor can complete the registration and onboarding flow and be approved on a tenant entirely through UI interactions without manual database changes.
- A Tenant Admin approving a vendor results in the vendor's existing products becoming visible on the storefront within one page load.
- Suspending a vendor at the tenant level or globally removes all their products from the affected storefront(s) immediately.
- A Vendor Admin's data queries never return records from other vendors, even when both are approved on the same tenant.
- Commission rates are calculated correctly at order confirmation using the immutable order snapshot.

## Tenant Isolation Rules

- Vendors themselves carry no `tenant_id` — they are global entities.
- The tenant-vendor relationship record (`tenant_vendors`) is tenant-scoped and holds the approval status and commission rate for each specific pairing.
- All vendor data queries on tenant-scoped routes are dual-scoped: `vendor_id = authenticated vendor` AND `tenant_id = current tenant`.
- Vendor payout configurations are scoped per `(vendor_id, tenant_id)` pair, meaning different payout accounts for each tenant relationship.
- A Vendor Admin cannot see or affect data from other vendors, even on the same tenant.
- Vendor Admin requests to tenants where their vendor is not approved are rejected at the middleware level before reaching any business logic.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Vendor | A global seller organization | No |
| VendorAdmin | A team member of a vendor organization | No (vendor-scoped) |
| VendorRole | A set of permissions for vendor team members | No (vendor-scoped) |
| TenantVendor | The approval relationship between a vendor and a tenant, including commission rate | Yes |
| VendorPayoutAccount | Payout configuration for a specific vendor-tenant relationship | Yes + vendor-scoped |

## Edge Cases

- If a tenant is suspended by a Platform Admin, all vendor admin sessions on that tenant are also blocked.
- A vendor applying to a tenant that has disabled the vendor marketplace feature receives an error explaining that the feature is not enabled.
- Revoking a vendor's global status after they already have products on multiple tenants removes those products from all tenant storefronts simultaneously.
- Changing a commission rate mid-settlement period affects only new orders; existing confirmed commission records remain at the rate that was active when the order was placed.

## Assumptions

- The vendor marketplace feature is toggleable per tenant via a feature flag (`vendor_marketplace_enabled`). When disabled, vendor-related endpoints return 404.
- Vendor document upload (business license, tax registration) is supported as file attachments during registration; format and mandatory fields are configurable by the Platform Admin.
- A vendor can apply to join a tenant independently, or a Tenant Admin can invite a vendor directly. Both paths result in the same approval workflow.
- Vendor approval status transitions: pending → approved, pending → rejected, approved → suspended, suspended → approved.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (vendor product ownership)
- **Enables**: 007-orders-inventory (vendor-scoped order views), 008-payments-finance (commission and settlement per vendor), 011-reporting-analytics (vendor revenue reports), 016-platform-operations (marketplace dispute management)

## Out of Scope

- Vendor self-service storefront customization
- Vendor-funded promotion campaigns (noted in business rules as requiring vendor approval; implementation deferred to promotions module)
- Vendor subscription tiers or platform listing fees
- Peer-to-peer customer messaging with vendors
