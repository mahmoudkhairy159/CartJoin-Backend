# Tenant Admin Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Tenant Admin is a tenant staff member responsible for day-to-day marketplace operations. This actor may manage catalog, vendors, orders, inventory, promotions, customer support, reports, or settings depending on assigned permissions.

Relationship to tenants: tenant-scoped to one tenant per authenticated session.

Relationship to vendors: manages tenant-vendor workflows only when granted vendor permissions.

Relationship to customers: manages tenant customer records, support tickets, orders, returns, and communications according to permissions.

Authentication guard: `auth:tenant-admin`.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Tenant data | Own tenant only |
| Vendors | Vendors connected to own tenant only |
| Vendor-admin data | Limited relationship visibility only |
| Customers | Own tenant customers |
| Branches | Own tenant branches, optionally limited by assigned branch |
| Reports | Own tenant reports; vendor breakdown only inside tenant |
| Settings | Only permitted tenant settings |

## 3. Business Capabilities

- View and manage tenant-scoped catalog, inventory, orders, customers, promotions, CMS, support, and reports.
- Review vendor applications and vendor product submissions when permission allows.
- Approve or reject reviews, returns, refunds, and support escalations within policy limits.
- Export tenant-scoped operational data.
- Assign tasks to warehouse, support, marketing, content, and finance roles.

## 4. Managed Modules

Tenant, Vendor, Vendor Admin relationship views, Customer/User, Branch, Product, Product Variant, Category, Brand, Inventory, Pricing, Cart, Wishlist, Order, Payment, Refund, Shipment, Shipping Provider, Address, Coupon, Promotion, Flash Sale, Review & Rating, CMS, Banner, FAQ, Notification, Support Ticket, Dashboard, Reports, Audit Log, Media/Upload, Import/Export, Localization, Settings, Tax, Commission, Settlement/Payout, Loyalty & Rewards, Store Credit/Wallet, Returns & RMA, Search, Marketplace Operations.

## 5. Business Workflows

### Product Publishing
1. Tenant Admin creates or reviews product details, variants, pricing, media, and category assignment.
2. System validates SKU uniqueness, required fields, vendor approval, inventory readiness, and publication rules.
3. Admin publishes, schedules, rejects, or requests changes.
4. Published product becomes visible only inside tenant storefront.

Expected outcome: only tenant-approved, tenant-scoped, valid products become visible.

### Order Management
1. Tenant Admin reviews new order.
2. System shows payment, inventory reservation, shipping, vendor split, and risk status.
3. Admin confirms operational status, assigns fulfillment, cancels where allowed, or escalates issue.
4. Customer and vendors receive relevant notifications.

Expected outcome: order progresses without breaking payment, inventory, vendor, or tenant constraints.

### Refund and Return Review
1. Customer or staff submits return/refund request.
2. Tenant Admin validates order ownership, refundable amount, return window, vendor line ownership, and product condition.
3. Admin approves, rejects, requests evidence, or escalates.
4. Approved refund triggers gateway or wallet workflow and audit logging.

Expected outcome: customer request is resolved inside policy and financial limits.

## 6. Dashboard Requirements

KPIs:
- Orders pending action.
- Products pending approval.
- Vendor applications pending review.
- Refunds/returns pending review.
- Low stock and fulfillment delays.
- Support SLA and unresolved tickets.

Charts:
- Sales by category/vendor/branch.
- Order status funnel.
- Return and refund reasons.
- Promotion usage.

Quick actions:
- Approve product.
- Assign order.
- Approve return.
- Reply to support ticket.
- Create coupon.
- Export order list.

## 7. Business Rules

- Tenant Admin cannot access another tenant's data.
- Tenant Admin can access only modules and actions granted by tenant role.
- Tenant Admin cannot grant permissions they do not hold.
- Tenant Admin cannot alter immutable order totals.
- Tenant Admin can approve vendor products only for current tenant.
- Tenant Admin cannot edit vendor-admin login credentials.
- Branch-limited tenant admins can manage only assigned branches and related fulfillment data.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Products | Create/update/publish/reject | Conditional | Own tenant and permission |
| Vendors | Invite/approve/reject/suspend | Conditional | Own tenant and permission |
| Orders | View/update/cancel | Conditional | Own tenant |
| Refunds/returns | Approve/reject | Conditional | Own tenant and threshold |
| Inventory | Adjust/transfer/export | Conditional | Own tenant or assigned branch |
| Customers | View/update/support | Conditional | Own tenant |
| Settings | View/update | Conditional | Own tenant and permission |
| Reports | View/export | Conditional | Own tenant |
| Other tenant data | Any | No | Not allowed |
| Vendor payout credentials | Edit | No unless finance permission | Own tenant/vendor relationship |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| New order | Database, push | High | Operations Admin if delayed |
| Vendor product submitted | Database, email | Medium | Tenant Owner if SLA breached |
| Return/refund requested | Database, email | High | Finance Admin if high value |
| Low stock | Database, push | Medium | Warehouse Manager |
| Support SLA breach | Database, email | High | Tenant Owner |
| Import/export completed | Database | Low | Requesting actor |

## 10. Reports & Analytics

- Sales and order reports.
- Product and catalog performance.
- Vendor performance inside tenant.
- Inventory and low-stock reports.
- Refund and return reports.
- Coupon, promotion, and flash sale reports.
- Customer and support reports.

## 11. Audit Requirements

Must audit:
- Product publication and rejection.
- Vendor approval and suspension.
- Order cancellation and status changes.
- Refund, return, wallet credit, and settlement actions.
- Inventory adjustments and transfers.
- Customer account changes.
- Settings, role, and permission updates.
- Data exports.

## 12. Future Enhancements

- Task queues by role and SLA.
- AI-assisted catalog moderation.
- Tenant admin workload analytics.
- Approval workflow builder for high-risk actions.
- Cross-branch operation views with branch-level permissions.
