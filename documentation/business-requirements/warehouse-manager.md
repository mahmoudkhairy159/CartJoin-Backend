# Warehouse Manager Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Warehouse Manager manages tenant branch, warehouse, pickup, inventory, reservation, packing, shipping, receiving, transfer, and stock adjustment operations.

Relationship to tenants: tenant-scoped, usually limited to one or more assigned branches or inventory locations.

Relationship to vendors: may handle vendor-owned stock only when the vendor has approved tenant relationship and branch access.

Relationship to customers: sees customer shipping information only for fulfillment tasks.

Authentication guard: `auth:tenant-admin` with warehouse/inventory permissions.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Inventory locations | Assigned tenant branches/warehouses |
| Stock balances/movements | Assigned tenant locations |
| Orders/shipments | Orders assigned to managed location |
| Vendor stock | Vendor-owned stock in assigned location only |
| Customer address | Fulfillment-needed shipment details only |
| Reports | Inventory and fulfillment reports for assigned scope |

## 3. Business Capabilities

- View stock balances, reservations, low stock, and movement history.
- Receive stock, adjust stock, transfer stock, and record movement reasons.
- Pick, pack, and hand off shipments.
- Manage branch pickup readiness and shipment events.
- Respond to inventory exceptions and backorder/preorder signals.
- Export inventory and fulfillment data for assigned scope.

## 4. Managed Modules

Branch, Inventory, Product Variant, Product reference, Order, Shipment, Shipping Provider, Address fulfillment view, Vendor stock view, Returns & RMA restocking, Notification, Dashboard, Reports, Audit Log, Import/Export.

## 5. Business Workflows

### Stock Adjustment
1. Warehouse Manager selects location and variant.
2. System validates tenant, branch assignment, vendor ownership where applicable, and adjustment reason.
3. Manager enters quantity change and evidence/comment.
4. System records adjustment and inventory movement.
5. Low-stock and audit events are updated.

Expected outcome: stock changes are traceable and scoped.

### Order Picking and Packing
1. Warehouse Manager receives fulfillment task.
2. Manager verifies reserved inventory and item list.
3. Manager picks items, reports shortages, packs order, and creates shipment handoff.
4. Customer, vendor, and operations receive relevant updates.

Expected outcome: order leaves warehouse with accurate shipment status.

### Return Restocking
1. Returned item arrives.
2. Manager inspects condition and matches RMA.
3. Manager marks restock, quarantine, damaged, or rejected.
4. Inventory movement is recorded.

Expected outcome: returned stock is handled according to policy.

## 6. Dashboard Requirements

KPIs:
- Orders waiting to pick/pack/ship.
- Low-stock and out-of-stock variants.
- Reservation expirations.
- Inbound returns awaiting inspection.
- Stock adjustment count.
- Branch fulfillment SLA.

Quick actions:
- Adjust stock.
- Transfer stock.
- Pick order.
- Mark packed.
- Print label.
- Restock return.

## 7. Business Rules

- Warehouse Manager cannot access inventory outside assigned tenant/branch scope.
- Vendor-owned stock requires both vendor approval and branch access.
- All manual adjustments require reason and audit trail.
- Inventory reservations cannot be manually deleted without authorized workflow.
- Shipment status updates must match allowed lifecycle transitions.
- Customer data is limited to fulfillment needs.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Inventory balances | View | Yes | Assigned locations |
| Inventory adjustments | Create | Conditional | Assigned locations and reason |
| Inventory transfers | Create/receive | Conditional | Assigned locations |
| Orders | View fulfillment details | Yes | Assigned location |
| Shipments | Create/update tracking | Conditional | Assigned location |
| Returns | Inspect/restock | Conditional | Assigned location |
| Products | Edit catalog | No | Catalog role required |
| Payments/refunds | Manage | No | Not allowed |
| Other branches | Access | No unless assigned | Branch-scoped |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| New fulfillment task | Database, push | High | Operations Admin if unaccepted |
| Low stock | Database | Medium | Tenant Admin |
| Critical out of stock | Database, push | High | Operations Admin |
| Return received | Database | Medium | Support/Returns team |
| Shipment label failed | Database, email | High | Operations Admin |

## 10. Reports & Analytics

- Inventory balance report.
- Inventory movement report.
- Stock adjustment report.
- Low-stock and out-of-stock report.
- Fulfillment SLA report.
- Returns restocking report.
- Branch workload report.

## 11. Audit Requirements

Must audit:
- Stock adjustments and transfers.
- Pick/pack/ship status changes.
- Return inspection decisions.
- Shipment label and tracking updates.
- Inventory imports/exports.
- Any override of reservation or fulfillment status.

## 12. Future Enhancements

- Barcode scanning workflow.
- Cycle count and stocktake.
- Wave picking and batch fulfillment.
- Warehouse mobile app.
- Automated replenishment recommendations.
