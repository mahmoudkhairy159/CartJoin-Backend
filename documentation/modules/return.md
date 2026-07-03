# Return Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\OrderReturn`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 (post-order) — build alongside or just after Review module

## Responsibility

Manages the full return / RMA (Return Merchandise Authorization) lifecycle:
user return request, tenant admin approval, physical return tracking,
inventory restocking, and refund or exchange processing. Connects directly
to the Order, Inventory, and Payment modules.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ReturnRequest` | `return_requests` | `tenant_id`, `order_id`, `user_id`, `status` (pending\|approved\|rejected\|received\|restocked\|refunded\|exchanged), `return_number`, `reason`, `notes`, `refund_method` (original_payment\|store_credit\|exchange), `approved_by_id`, `received_at`, `restocked_at` |
| `ReturnItem` | `return_items` | `return_request_id`, `order_item_id`, `variant_id`, `quantity_requested`, `quantity_received`, `condition` (new\|good\|damaged\|unusable), `restock` (unsignedTinyInteger, default 1) |
| `ReturnShipment` | `return_shipments` | `return_request_id`, `carrier`, `tracking_number`, `tracking_url`, `shipped_at`, `received_at` |

## Database Tables

### `return_requests`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | soft ref (no FK) |
| `user_id` | bigint unsigned | nullable (soft ref) |
| `return_number` | varchar | — |
| `status` | enum(pending, approved, rejected, received, restocked, refunded, exchanged) | default `pending` |
| `reason` | varchar | nullable |
| `notes` | text | nullable |
| `refund_method` | enum(original_payment, store_credit, exchange) | nullable |
| `approved_by_id` | bigint unsigned | nullable |
| `exchange_order_id` | bigint unsigned | nullable |
| `received_at` | timestamp | nullable |
| `restocked_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, return_number)`. Indexes: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, user_id)`, `INDEX(tenant_id, status)`

---

### `return_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `return_request_id` | bigint unsigned | FK → return_requests, cascade |
| `order_item_id` | bigint unsigned | soft ref (no FK) |
| `variant_id` | bigint unsigned | nullable (soft ref) |
| `quantity_requested` | int unsigned | default `0` |
| `quantity_received` | int unsigned | default `0` |
| `condition` | enum(new, good, damaged, unusable) | default `new` |
| `restock` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(return_request_id)`, `INDEX(order_item_id)`

---

### `return_shipments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `return_request_id` | bigint unsigned | FK → return_requests, cascade |
| `carrier` | varchar | nullable |
| `tracking_number` | varchar | nullable |
| `tracking_url` | varchar | nullable |
| `shipped_at` | timestamp | nullable |
| `received_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(return_request_id)`, `INDEX(tracking_number)`

---

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ReturnServiceInterface` | `ReturnService` |
| `ReturnPolicyServiceInterface` | `ReturnPolicyService` |

### Key Service Methods
- `checkEligibility(Order $order, User $user): ReturnEligibilityResult`
- `create(Order $order, array $items, User $user): ReturnRequest`
- `approve(ReturnRequest $return, TenantAdmin $actor): ReturnRequest`
- `reject(ReturnRequest $return, string $reason): ReturnRequest`
- `markReceived(ReturnRequest $return, array $receivedItems): ReturnRequest`
- `restock(ReturnRequest $return): ReturnRequest` — calls `InventoryService::addStock()`
- `issueRefund(ReturnRequest $return, string $method, float $amount): ReturnRequest`

## Return Status Lifecycle

```
pending → approved → received → restocked → refunded
                 → rejected
                                          → exchanged
```

Every transition recorded with actor + timestamp.

## Business Rules

- Return allowed only within `tenant_settings.return_window_days` of `order.delivered_at`
- Non-returnable categories blocked at eligibility check
- Restocking: only items with `condition IN (new, good)` and `restock = true`
- Restocking fires `inventory_movements` entry with `type = return`
- Exchange creates a new order with zero payment (linked via `exchange_order_id`)
- Return number: `{TENANT_CODE}-RTN-{YYYYMM}-{SEQUENCE}`

## ACL Permission Keys (`config/acl.php`)

```
returns.show
returns.approve
returns.reject
returns.mark_received
returns.restock
returns.refund
returns.export
return_policy.manage
```

## API Endpoints

```
// user surface
GET   /api/user/orders/{order}/return-eligibility
POST  /api/user/orders/{order}/returns
GET   /api/user/returns
GET   /api/user/returns/{return}

// Tenant admin surface
GET              /api/tenant/returns
GET|PUT          /api/tenant/returns/{return}
POST             /api/tenant/returns/{return}/approve
POST             /api/tenant/returns/{return}/reject   { reason }
POST             /api/tenant/returns/{return}/mark-received
POST             /api/tenant/returns/{return}/restock
POST             /api/tenant/returns/{return}/refund   { method, amount }
GET              /api/tenant/returns/export
GET|PUT          /api/tenant/return-policy

// Admin surface
GET              /api/admin/returns
```

## Events

| Event | Trigger | Listener Action |
|---|---|---|
| `ReturnRequested` | User submits | Notify tenant admin |
| `ReturnApproved` | Approved | Email instructions to user |
| `ReturnRejected` | Rejected | Email reason to user |
| `ReturnReceived` | Marked received | Trigger restock/refund workflow |
| `ReturnRestocked` | Inventory added | Update balance, audit log |
| `ReturnRefunded` | Refund issued | Notify user |

## Dependencies

`Core`, `Tenant`, `User`, `Order`, `Inventory`, `Payment`, `Notification`

---

## Return (OrderReturn) — Business Feature Brief

> Module folder: `Modules/OrderReturn`.

### Problem & outcome

Post-delivery problems need a governed path back: eligibility windows, RMA authorization, item inspection, and refund linkage. Outcome: return requests per order line with a state machine (`requested → approved → in_transit → received → inspected → resolved`), vendor participation on their lines, and Refund/Inventory hooks on resolution.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Request return within window, ship back, track RMA | Own orders |
| Tenant Admin | `auth:tenant-api` | Approve/deny, inspect, resolve (refund/replace/reject) | Own tenant |
| Vendor Admin | `auth:vendor-api` | Approve/inspect returns on own sub-order lines (per tenant policy); set restocking decision | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Dispute escalations | All tenants |

### User stories (MVP)

- As a **buyer**, I want clear eligibility (window, condition, non-returnable flags), so that requests aren't a lottery.
  - Acceptance: `return_window_days` from tenant settings evaluated against delivery date; non-returnable products flagged at product level.
- As a **vendor admin**, I want to inspect returned items for my lines and record restock vs write-off, so that my inventory stays truthful.
  - Acceptance: restock writes an Inventory movement (`return` type); write-off requires reason code.
- As a **tenant admin**, I want resolution to trigger Refund with the inspected amount, so that money follows process.

### Marketplace scenarios

Cross-vendor order: one return request may span lines from multiple vendors → split into per-vendor return units mirroring sub-orders. Vendor on multiple tenants: policies and windows are per tenant.

### Notifications & audit / KPIs / risks

Notify all parties at each transition; audit full history with actor + evidence photos. KPIs: return rate by product/vendor, time-to-resolution, restock ratio. Risks: return fraud (photo evidence, serial checks Phase 2), buyer ships wrong item (inspection mismatch state), carrier loss in reverse logistics (liability decision).

### Open decisions

1. Who pays return shipping per reason (defective = vendor/tenant, remorse = buyer)?
2. Replacement flow in MVP or refund-only first (recommended)?
