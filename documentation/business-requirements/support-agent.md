# Support Agent Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Support Agent resolves customer, tenant, vendor, order, refund, return, and marketplace inquiries. This role may be platform-level or tenant-level depending on organization structure.

Relationship to tenants: platform support may handle cross-tenant escalations; tenant support is limited to one tenant.

Relationship to vendors: can communicate with vendors only for support cases involving authorized tenant/vendor/order context.

Relationship to customers: can view customer records needed for support resolution but cannot perform unrestricted account actions.

Authentication guard: `auth:admin` for platform support or `auth:tenant-admin` for tenant support.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Support tickets | Assigned scope: global for platform support, own tenant for tenant support |
| Customers | Support-relevant customer data only |
| Orders/payments/refunds/returns | Records linked to support case and authorized tenant |
| Vendors | Vendor data linked to the support case |
| Internal notes | Authorized support staff only |
| Reports | Support SLA and workload reports |

## 3. Business Capabilities

- View, assign, reply to, escalate, merge, close, and reopen support tickets.
- Add internal notes, attach evidence, and link tickets to orders, returns, refunds, vendors, products, or customers.
- Request customer or vendor information.
- Escalate financial cases to Finance Admin and operational cases to Operations Admin.
- Trigger approved customer notifications.
- Export support evidence where permitted.

## 4. Managed Modules

Support Ticket, Customer/User, Order, Payment view, Refund view, Returns & RMA, Vendor view, Vendor Admin relationship view, Product view, Shipment tracking, Notification, Audit Log, Reports, Media/Upload, Marketplace Operations, FAQ/CMS reference.

## 5. Business Workflows

### Customer Support Case
1. Support Agent receives ticket.
2. Agent verifies tenant, customer identity, and linked order or issue.
3. Agent reviews relevant order, shipment, refund, return, and communication history.
4. Agent replies, resolves, assigns, or escalates.
5. System records SLA status and audit trail.

Expected outcome: customer issue is resolved without exposing unrelated data.

### Vendor Dispute Support
1. Vendor opens dispute about order, return, payout, or product decision.
2. Support Agent validates vendor assignment and tenant-vendor relationship.
3. Agent collects evidence and routes finance/operations/product moderation decisions.
4. Agent communicates final decision and closes dispute.

Expected outcome: vendor receives traceable resolution.

## 6. Dashboard Requirements

KPIs:
- Open tickets, assigned tickets, overdue tickets.
- First response time and resolution time.
- SLA breach count.
- Ticket volume by topic, tenant, vendor, product, and order status.
- Escalation backlog.

Quick actions:
- Assign ticket.
- Reply with template.
- Escalate to finance/operations.
- Link order/refund/return.
- Add internal note.

## 7. Business Rules

- Support Agent sees only data necessary to resolve authorized cases.
- Tenant support cannot access another tenant's tickets or customers.
- Vendor-related ticket visibility requires tenant and vendor relationship validation.
- Support Agent cannot approve refunds, payouts, settlements, or inventory adjustments unless separately granted.
- Internal notes are never visible to customers or vendors.
- Sensitive customer data must be masked unless required for support action.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Support tickets | View/reply/assign/close | Yes | Assigned support scope |
| Internal notes | Create/view | Yes | Support/admin only |
| Customers | View limited profile | Conditional | Linked tenant/case |
| Orders | View | Conditional | Linked tenant/case |
| Refunds/returns | View/escalate | Conditional | Linked tenant/case |
| Refunds/payouts | Approve | No | Finance role required |
| Vendors | View/support conversation | Conditional | Linked case |
| Reports | View support reports | Yes | Assigned scope |
| Other tenant data | Any | No | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Ticket assigned | Database, email | Medium | Team lead if unaccepted |
| SLA near breach | Database, push | High | Support lead |
| Customer reply received | Database | Medium | Assigned agent |
| Finance escalation required | Database, email | High | Finance Admin |
| Operations escalation required | Database, email | High | Operations Admin |

## 10. Reports & Analytics

- Ticket volume by category, tenant, vendor, and channel.
- SLA compliance report.
- Agent productivity report.
- Escalation and resolution reason report.
- Customer satisfaction and repeat-contact report.

## 11. Audit Requirements

Must audit:
- Ticket assignment and reassignment.
- Customer/vendor replies sent by agent.
- Internal notes and evidence uploads.
- Data viewed through support case context.
- Escalation decisions.
- Ticket closure and reopening.

## 12. Future Enhancements

- AI-assisted ticket classification.
- Suggested replies and knowledge base linking.
- SLA automation and escalation trees.
- Customer sentiment scoring.
- Support quality review workflow.
