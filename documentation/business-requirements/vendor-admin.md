# Vendor Admin Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Vendor Admin represents seller-side staff who manage one or more vendor organizations across approved tenant marketplaces. Vendor admins authenticate through a dedicated vendor guard and can operate only where both vendor assignment and tenant-vendor approval exist.

Relationship to tenants: can access only tenants where an assigned vendor has an approved relationship.

Relationship to vendors: can belong to multiple vendors and can switch active vendor/tenant workspace according to assignments and permissions.

Relationship to customers: sees only customer/order information required to fulfill vendor-owned order items and support vendor-related issues.

Authentication guard: `auth:vendor`.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Vendor profile | Assigned vendors only |
| Tenant workspaces | Approved tenant-vendor relationships only |
| Products/variants/media | Current vendor plus current tenant only |
| Inventory | Current vendor plus current tenant, optionally assigned branch/location |
| Orders | Order items belonging to current vendor in current tenant |
| Refunds/returns | Vendor-owned order lines only |
| Payouts/settlements | Current vendor plus current tenant |
| Customers | Minimal fulfillment/support information only |

## 3. Business Capabilities

- Manage vendor profile, documents, payout account, team, and roles when permitted.
- Switch active vendor and tenant workspace.
- Create, update, import, export, and submit products for tenant approval.
- Manage variants, pricing inputs, media, and inventory for vendor-owned listings.
- Fulfill vendor order items, add tracking, respond to returns and refund requests.
- View vendor dashboards, commissions, settlements, payouts, and performance reports.
- Open and respond to support tickets related to vendor operations.

## 4. Managed Modules

Auth, Vendor, Vendor Admin, Product, Product Variant, Category reference, Brand reference, Inventory, Pricing, Order, Refund, Shipment, Shipping Provider, Address reference, Promotion participation, Review & Rating responses, Notification, Support Ticket, Dashboard, Reports, Audit Log, Media/Upload, Import/Export, Commission, Settlement/Payout, Returns & RMA, Search visibility, Marketplace Operations.

## 5. Business Workflows

### Vendor Workspace Selection
1. Vendor Admin logs in with credentials.
2. System validates vendor-admin status and available vendor assignments.
3. Vendor Admin selects vendor and tenant workspace.
4. System validates `tenant_vendors.status = approved`.
5. Session is scoped to selected vendor and tenant.

Expected outcome: all subsequent actions are dual-scoped by vendor and tenant.

### Product Submission
1. Vendor Admin creates product, variants, media, price, and category assignment.
2. System validates tenant, vendor ownership, SKU uniqueness, required attributes, and restricted content rules.
3. Vendor Admin submits product for review.
4. Tenant Admin approves, rejects, or requests changes.
5. Approved product becomes visible only for that tenant and vendor relationship.

Expected outcome: vendor product cannot appear without tenant approval where required.

### Vendor Fulfillment
1. Vendor Admin receives order item notification.
2. Vendor Admin reviews items belonging to active vendor and tenant.
3. Vendor Admin prepares shipment, adds tracking, and updates fulfillment status.
4. Customer and tenant operations receive shipment updates.

Expected outcome: vendor fulfills only their own order items.

### Settlement Review
1. Vendor Admin opens settlement statement.
2. System shows eligible order lines, commission, refunds, adjustments, and payout status.
3. Vendor Admin exports statement or raises dispute.
4. Finance Admin reviews dispute if submitted.

Expected outcome: vendor has transparent tenant-specific financial visibility.

## 6. Dashboard Requirements

KPIs:
- Sales by active tenant and vendor.
- Open order items and fulfillment SLA.
- Products pending approval, rejected, inactive, or out of stock.
- Return/refund requests awaiting vendor response.
- Commission, settlement, and payout status.
- Support tickets and tenant messages.

Charts:
- Revenue trend by tenant.
- Product performance.
- Fulfillment delay trend.
- Return reason breakdown.

Quick actions:
- Switch tenant/vendor workspace.
- Add product.
- Import products.
- Fulfill order.
- Respond to return.
- View payout statement.

## 7. Business Rules

- Vendor Admin must never use `auth:admin`, `auth:tenant-admin`, or customer guard.
- Every action requires active vendor assignment and approved tenant-vendor relationship.
- Vendor Admin cannot access another vendor's products, orders, inventory, payouts, or tickets.
- Vendor Admin cannot approve their own tenant application or product publication.
- Vendor Admin cannot view full customer profile unless required for fulfillment/support.
- Vendor Admin cannot change commission, settlement, or payout status.
- Vendor Admin cannot bypass tenant product policy, tax policy, shipping policy, or restricted product rules.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Vendor profile | View/update | Conditional | Assigned vendor |
| Vendor team | Invite/update/remove | Conditional | Assigned vendor and permission |
| Tenant workspace | Switch | Conditional | Approved tenant-vendor relationship |
| Products | Create/update/import/export | Yes | Active vendor plus tenant |
| Products | Publish directly | Conditional | Tenant auto-publish setting |
| Inventory | Adjust | Conditional | Active vendor plus tenant/location |
| Orders | View/fulfill | Yes | Vendor-owned order items |
| Refunds/returns | Respond | Yes | Vendor-owned order items |
| Commission/settlement/payout | View/export | Yes | Active vendor plus tenant |
| Customers | View full profile | No | Not allowed |
| Tenant settings | Update | No | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Vendor approved/rejected/suspended | Email, database | High | Vendor owner |
| Product approved/rejected | Email, database | Medium | Product manager |
| New vendor order item | Database, push | High | Vendor operations |
| Fulfillment SLA nearing breach | Database, email | High | Vendor owner, tenant operations |
| Return/refund request | Database, email | High | Vendor operations |
| Settlement generated | Database, email | Medium | Vendor finance |

## 10. Reports & Analytics

- Vendor revenue by tenant.
- Product performance and conversion.
- Inventory and low-stock report.
- Fulfillment SLA report.
- Returns/refunds by reason.
- Commission, settlement, and payout statement.
- Product approval and rejection report.

## 11. Audit Requirements

Must audit:
- Vendor login, tenant switch, vendor switch.
- Team invitations and role changes.
- Product create/update/delete/submit actions.
- Inventory adjustments.
- Order fulfillment updates and tracking changes.
- Return/refund responses.
- Payout account updates and document uploads.
- Exported statements and reports.

## 12. Future Enhancements

- Multi-vendor account switcher with delegated vendor roles.
- Vendor scorecards and SLA coaching.
- Vendor dispute workflow for settlement lines.
- Bulk catalog quality recommendations.
- Vendor API access for ERP integrations.
