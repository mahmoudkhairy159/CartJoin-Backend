# Tenant Owner Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Tenant Owner is the business owner or primary accountable representative for one tenant storefront or marketplace. This actor has the highest tenant-scoped authority and owns commercial configuration, staff delegation, vendor relationship policy, financial preferences, and storefront governance.

Relationship to tenants: belongs to exactly one tenant context per account session and manages that tenant's business data.

Relationship to vendors: approves, rejects, suspends, configures commission, and governs vendors selling on the tenant marketplace.

Relationship to customers: owns customer experience policies, support escalation rules, refund policies, retention settings, and customer-facing content.

Authentication guard: `auth:tenant-admin` with owner status or equivalent tenant-owner permission set.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Tenant records | Own tenant only |
| Tenant admins and roles | Own tenant only |
| Vendors | Vendor relationships for own tenant only |
| Vendor admins | Visibility through approved/pending vendor relationship; no direct identity ownership |
| Customers | Own tenant customers |
| Orders, inventory, payments, refunds | Own tenant only |
| Branches and warehouses | Own tenant only |
| Reports | Own tenant and vendor breakdowns inside tenant |

## 3. Business Capabilities

- Manage tenant profile, domains, settings, branding, locales, currency, tax mode, and feature flags.
- Invite and manage tenant admins and specialized staff roles.
- Approve, reject, suspend, reactivate, and configure vendors for the tenant.
- Define commission, payout schedule, vendor product approval behavior, return policy, shipping strategy, and customer support policy.
- Manage all tenant catalog, order, inventory, marketing, content, customer, and reporting functions.
- Approve sensitive actions such as high-value refunds, payout holds, and manual wallet credits when policy requires owner approval.

## 4. Managed Modules

Tenant, Auth, Vendor, Vendor Admin relationship views, Branch, Product, Product Variant, Category, Brand, Inventory, Pricing, Cart, Wishlist, Order, Payment, Refund, Shipment, Shipping Provider, Address, Coupon, Promotion, Flash Sale, Review & Rating, CMS, Banner, FAQ, Notification, Support Ticket, Dashboard, Reports, Audit Log, Media/Upload, Import/Export, Localization, Settings, Tax, Commission, Settlement/Payout, Loyalty & Rewards, Store Credit/Wallet, Returns & RMA, Recommendation Engine, Search, Marketplace Operations.

## 5. Business Workflows

### Tenant Configuration
1. Tenant Owner updates business profile, domain, currency, locale, tax, checkout, and notification settings.
2. System validates the settings do not conflict with platform policy.
3. Affected cache, storefront configuration, and search metadata are refreshed.
4. Staff and customers receive notifications only when the change affects operations.

Expected outcome: tenant storefront operates with correct business rules.

### Vendor Approval
1. Vendor applies or is invited to tenant marketplace.
2. Tenant Owner reviews documents, profile, categories, service levels, and proposed terms.
3. Owner approves, rejects, or requests more information.
4. Approved vendor receives tenant workspace access through vendor-admin guard.
5. Commission and payout rules become active for that vendor-tenant relationship.

Expected outcome: vendor can operate only inside approved tenant scope.

### Staff Delegation
1. Owner creates role with specific permissions.
2. Owner invites tenant admin or specialized manager.
3. Staff member accepts and can access only permitted tenant modules.
4. Audit log records role assignment and permission changes.

Expected outcome: duties are delegated without losing tenant isolation or accountability.

## 6. Dashboard Requirements

KPIs:
- Revenue, GMV, net sales, refunds, average order value.
- Orders by status, fulfillment SLA, cancellation rate.
- Vendor applications, active vendors, suspended vendors, vendor performance.
- Inventory health, low stock, out-of-stock products.
- Customer growth, repeat purchase rate, support SLA.
- Marketing campaign performance.

Charts:
- Sales by day/week/month.
- Sales by vendor, category, branch, and channel.
- Refund and return trends.
- Inventory movement and low-stock trend.

Quick actions:
- Approve vendor.
- Create promotion.
- Review pending products.
- Approve refund.
- Assign support ticket.
- Export financial report.

## 7. Business Rules

- Tenant Owner cannot access another tenant's data.
- Tenant Owner cannot grant permissions that exceed tenant-owner policy boundaries set by the platform.
- Vendor approval applies only to the current tenant; global vendor suspension remains platform-owned.
- Tenant Owner can configure commission only for tenant-vendor relationships they own.
- Tenant Owner cannot edit vendor-admin global identity, only relationship-level access and vendor permissions exposed to tenant.
- All financial, staff, vendor, and settings actions are audited.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Tenant settings | View/update | Yes | Own tenant |
| Tenant admins | Invite/update/suspend | Yes | Own tenant |
| Roles/permissions | Manage | Yes | Own tenant |
| Vendors | Approve/reject/suspend/reactivate | Yes | Own tenant relationships |
| Vendor admins | View relationship users | Conditional | Own tenant/vendor relationship |
| Products | Create/update/publish/reject | Yes | Own tenant |
| Orders | View/update/cancel | Yes | Own tenant |
| Refunds/returns | Approve/reject | Yes | Own tenant |
| Settlements/payouts | View/approve with policy | Yes | Own tenant |
| Platform settings | Manage | No | Not allowed |
| Other tenant data | Any | No | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Vendor application submitted | Database, email | High | Owner or Operations Admin |
| High-value refund pending | Database, email | High | Finance Admin if not handled |
| Low stock critical | Database, push | Medium | Warehouse Manager |
| Payment provider issue | Database, email | Critical | Platform and tenant finance |
| Support SLA breach | Database, email | High | Support Agent, Owner |
| Staff permission changed | Database | Medium | Audit only unless sensitive |

## 10. Reports & Analytics

- Tenant revenue and profitability reports.
- Vendor performance and commission reports.
- Order, refund, return, and cancellation reports.
- Inventory, branch, and fulfillment reports.
- Customer acquisition, retention, loyalty, and wallet reports.
- Campaign, coupon, promotion, flash sale, and CMS engagement reports.
- Staff activity and audit reports.

## 11. Audit Requirements

Must audit:
- Tenant settings and feature flag changes.
- Staff invitations, role changes, and suspensions.
- Vendor approval, rejection, suspension, commission changes.
- Product publication, rejection, and moderation decisions.
- Refund, return, wallet credit, settlement, and payout approvals.
- Report exports and customer data exports.

## 12. Future Enhancements

- Owner approval workflows for high-risk actions.
- Tenant governance scorecards.
- Automated vendor score and recommendation.
- Delegated multi-branch ownership.
- Tenant-level business planning and forecasting dashboard.
