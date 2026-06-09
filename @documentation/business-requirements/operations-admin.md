# Operations Admin Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Operations Admin manages marketplace execution: order flow, fulfillment coordination, vendor SLA, branch operations, incident response, operational escalations, imports/exports, queue health, and day-to-day marketplace reliability.

Relationship to tenants: platform operations may operate across tenants; tenant operations operates only inside one tenant.

Relationship to vendors: monitors vendor fulfillment, product moderation queues, SLA breaches, and operational disputes.

Relationship to customers: can view customer/order context necessary for fulfillment and support escalation.

Authentication guard: `auth:admin` for platform operations or `auth:tenant-admin` for tenant operations.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Orders/shipments | Authorized platform or tenant scope |
| Vendors | Operational view for active tenant or cross-tenant platform operations |
| Inventory/branches | Authorized tenant/branch scope |
| Imports/exports/jobs | Operational job status and retry controls |
| Support escalations | Cases assigned to operations |
| Reports | Operational reports in authorized scope |

## 3. Business Capabilities

- Monitor order lifecycle, fulfillment exceptions, vendor SLA, and branch workload.
- Assign orders, shipments, support escalations, and operational tasks.
- Review failed jobs, imports, exports, webhook processing, and search indexing lag.
- Coordinate vendor operational issues and marketplace incidents.
- Trigger approved retries for failed non-financial jobs.
- Place tenant storefront into maintenance mode if authorized.

## 4. Managed Modules

Marketplace Operations, Order, Inventory, Shipment, Shipping Provider, Branch, Vendor, Vendor Admin relationship views, Product moderation queue, Import/Export, Dashboard, Reports, Notification, Support Ticket, Audit Log, Search operational status, Media processing status, Settings operational fields.

## 5. Business Workflows

### Fulfillment Exception Handling
1. Operations Admin receives delayed order or shipment alert.
2. Admin reviews tenant, branch, vendor, inventory, payment, and shipment status.
3. Admin assigns action to warehouse, vendor, shipping provider, or support.
4. Customer and internal teams receive status updates.
5. SLA outcome is recorded.

Expected outcome: delayed order is resolved or escalated with traceability.

### Vendor SLA Management
1. System detects vendor order item approaching SLA breach.
2. Operations Admin reviews vendor workload and affected orders.
3. Admin warns vendor, reassigns where policy allows, or escalates to tenant owner.
4. Vendor score and SLA report are updated.

Expected outcome: vendor accountability is enforced within tenant relationship.

### Operational Incident
1. Alert is raised for failed jobs, webhook outage, import failure, search lag, or provider issue.
2. Operations Admin assesses impact by tenant, vendor, module, and customer scope.
3. Admin coordinates fix, retry, communication, or maintenance mode.
4. Incident report is created after resolution.

Expected outcome: incident is resolved with operational evidence.

## 6. Dashboard Requirements

KPIs:
- Orders pending fulfillment, delayed, cancelled, disputed.
- Vendor SLA breaches and at-risk orders.
- Queue depth, failed jobs, import/export failures.
- Shipment exceptions and carrier errors.
- Branch workload and inventory constraints.

Charts:
- Fulfillment time by branch/vendor.
- Operational exceptions by module.
- Job failure trend.
- SLA trend by vendor.

Quick actions:
- Assign fulfillment task.
- Retry safe job.
- Escalate vendor SLA.
- Trigger maintenance notice.
- Export operational report.

## 7. Business Rules

- Operations Admin cannot approve financial payouts or refunds unless also granted finance permission.
- Tenant operations cannot access other tenants.
- Vendor operational views require vendor-tenant relationship validation.
- Job retries must be idempotent and audited.
- Operations Admin cannot change immutable order totals.
- Customer communication must use approved templates where required.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Orders | View/assign/update operational status | Yes | Authorized scope |
| Shipments | View/update/escalate | Yes | Authorized scope |
| Inventory | View/coordinate | Conditional | Tenant/branch scope |
| Vendors | View SLA/warn/escalate | Conditional | Authorized tenant/vendor |
| Jobs/imports/exports | View/retry/cancel safe jobs | Conditional | Authorized scope |
| Refunds/payouts | Approve | No | Finance required |
| Settings | Maintenance/operational flags | Conditional | Authorized scope |
| Other tenant data | Any | No for tenant ops | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Fulfillment SLA at risk | Database, push | High | Tenant Owner |
| Vendor SLA breach | Database, email | High | Vendor Admin and Tenant Owner |
| Failed critical job | Database, email | Critical | Platform Admin |
| Import/export failure | Database | Medium | Requesting actor |
| Provider outage | Email, database | Critical | Platform and tenant operations |

## 10. Reports & Analytics

- Fulfillment SLA report.
- Vendor operational performance report.
- Shipment exception report.
- Queue and job health report.
- Branch workload report.
- Import/export operational report.
- Incident postmortem report.

## 11. Audit Requirements

Must audit:
- Order assignment and operational status changes.
- Shipment updates and provider retries.
- Vendor warnings and SLA escalations.
- Job retry/cancel actions.
- Maintenance mode changes.
- Incident creation and closure.
- Operational exports.

## 12. Future Enhancements

- Operations command center.
- Automated SLA routing and escalation.
- Carrier performance optimization.
- Predictive fulfillment delay alerts.
- Operational playbooks and incident templates.
