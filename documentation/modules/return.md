# Return Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\OrderReturn`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`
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
GET   /api/orders/{order}/return-eligibility
POST  /api/orders/{order}/returns
GET   /api/returns
GET   /api/returns/{return}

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
