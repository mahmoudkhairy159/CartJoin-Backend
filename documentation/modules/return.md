# Return Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented for inspected refunds and guarded like-for-like replacements.

**Namespace**: `Modules\OrderReturn`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 (post-order) — build alongside or just after Review module

## Responsibility

Manages the full return / RMA (Return Merchandise Authorization) lifecycle:
user return request, tenant admin approval, physical return tracking,
inventory restocking, and refund or exchange processing. Connects directly
to the Order, Inventory, and Payment modules.

### Recovering a carrier pickup

On tenant return detail, use the retained Bosta pickup card for an uncertain
submission. While the carrier is enabled for the store, a staff member with
`returns.update` and `shipping-labels.create` can ask to recover an existing
pickup using its carrier tracking number. The system verifies the original
account and reference before it attaches the pickup. If it cannot verify that
the pickup exists or definitively ended before collection, the review hold
stays in place. When the carrier is disabled, authorized staff can still inspect
saved pickup evidence. Physical receipt, inspection, refunds and exchanges use
the return workflow. See the [pickup API and eligibility](shipping-provider.md#bosta-customer-return-pickup).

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
- `checkEligibility(Order $order, array $lines, int $tenantId): array` evaluates
  the return policy for an order in the active tenant. An order outside that
  tenant returns a 404 at the API boundary.
- `preview(Order $order, array $items): ReturnPreviewResult` — eligibility + the
  refund that would result, without mutating anything
- `create(Order $order, array $items, User $user): ReturnRequest`
- `approve(ReturnRequest $return, TenantAdmin $actor): ReturnRequest`
- `reject(ReturnRequest $return, string $reason): ReturnRequest`
- `markReceived(ReturnRequest $return, array $receivedItems): ReturnRequest`
- `restock(ReturnRequest $return): ReturnRequest` — calls `InventoryService::addStock()`
- `issueRefund(ReturnRequest $return, string $method): ReturnRequest` — delegates
  the amount to `RefundServiceInterface`, computed from **inspected** quantities

`preview()` composes `checkEligibility()` with `Modules/Refund`'s own
`RefundService::preview()` rather than recomputing refund math here — one
canonical source for the numbers a customer is shown before they commit
(see [refund.md](refund.md) § Refund Allocation).

`issueRefund()` deliberately takes no `$amount`. The refundable figure is
derived from the inspected/accepted quantities and validated by Refund's
headroom check; letting a caller pass an arbitrary amount is how a return
refunds more than the customer actually sent back.

## Return Status Lifecycle

```
pending → approved → received → restocked → refunded
                 → rejected
                                          → exchanged
```

Every transition recorded with actor + timestamp.

## Business Rules

- Eligibility uses live, retained parcel evidence and allocated quantities for
  each purchased line. Undelivered units and test observations add no eligible
  quantity. Historical orders without a manifest or retained parcel evidence
  may use an explicit Delivered history entry.
- The vendor scope uses the seller recorded on the original order and each
  purchased line. Tenant staff review missing or contradictory seller evidence.
- Non-returnable categories blocked at eligibility check
- Restocking: only items with `condition IN (new, good)` and `restock = true`
- Restocking fires `inventory_movements` entry with `type = return`
- The refund action accepts original payment and store credit. After
  inspection, `POST /api/tenant/v1/returns/{id}/exchange` uses `returns.exchange`
  and an operator reason (10–1000 characters) to place one linked replacement
  for the same variant, seller and inspected units. The endpoint is gated by
  `RETURN_EXCHANGES_ENABLED`, default off. An unavailable variant, unfulfillable
  stock, unresolved original delivery address, or refund already requested
  leaves the return unchanged. Replays return the same replacement.
- The replacement order has zero charge and its own fulfillment history.
  It is linked through `exchange_order_id` and carries the immutable
  `replacement_for_return_id` source. It leaves the original invoice and
  payment untouched. It does not count as a sale or create commission,
  loyalty, or payment records. An authorized buyer tracks the replacement by
  order number and parcels from the original return.
- Return number: `{TENANT_CODE}-RTN-{YYYYMM}-{SEQUENCE}`
- Refund amount comes from **inspected** quantities, never the requested ones —
  a customer who requests 3 back and returns 2 is refunded for 2
- **Restock and refund are deliberately not one transaction.** Once a refund is
  dispatched the money has moved (or, for manual gateways, has been committed
  as owed); if the restock or status cascade then fails, raise a
  `Log::critical` reconciliation incident rather than rolling back a refund
  that already exists. Same rule as [refund.md](refund.md) § Rules.
- Request creation, receipt, and restock take the store and order locks.
  Inspection releases unused units. Restocking requires an unambiguous
  original inventory location and commits with the line and status receipt.
- `refund_progress` on buyer and staff reads reflects the retained refund
  command. The values are `pending`, `partial`, `attention`, and `settled`.
  A tenant-scoped maintenance job reconciles every five minutes. A return
  moves to Refunded when all required legs have settled.
- No restocking or cancellation fee is applied in the MVP: the refund is the
  full inspected line value including tax (see Open decisions)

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

All surfaces are versioned under `/v1`. Cross-tenant, cross-vendor and
cross-customer reads return **404, not 403**.

```
// User surface — auth:user-api
GET   /api/user/v1/orders/{order}/return-eligibility
POST  /api/user/v1/orders/{order}/returns/preview   { lines[] } → eligibility + refund preview, no mutation
POST  /api/user/v1/orders/{order}/returns           { lines[], reason?, notes? }
GET   /api/user/v1/returns
GET   /api/user/v1/returns/{return}
POST  /api/user/v1/returns/{return}/shipment        { carrier, tracking_number, tracking_url?, shipped_at? }
                                                    reverse logistics; only while `approved`

// Tenant admin surface — auth:tenant-api, per-action tenantPermission
GET   /api/tenant/v1/returns                              returns.show
GET   /api/tenant/v1/returns/{return}                     returns.show
PUT   /api/tenant/v1/returns/{return}    { notes }        returns.update   — notes only; `status` is rejected
POST  /api/tenant/v1/returns/{return}/approve             returns.approve
POST  /api/tenant/v1/returns/{return}/reject  { reason }  returns.reject
POST  /api/tenant/v1/returns/{return}/mark-received       returns.mark_received
      { items:[{return_item_id, quantity_received, condition, restock}] }
POST  /api/tenant/v1/returns/{return}/restock             returns.restock  — idempotent
POST  /api/tenant/v1/returns/{return}/refund  { method }  returns.refund
      no `amount` — an `amount` key is REJECTED (`prohibited`), not ignored
GET   /api/tenant/v1/return-policy                        return_policy.manage

// Vendor surface — auth:vendor-api + ResolveVendorTenantMiddleware
GET   /api/vendor/v1/returns                              returns.show     — own lines only
GET   /api/vendor/v1/returns/{return}                     returns.show     — own lines only
POST  /api/vendor/v1/returns/{return}/inspect             returns.inspect  — advisory; never writes status
      { items:[{return_item_id, condition?, restock?, vendor_recommendation?, inspection_notes?}] }

// Admin surface — auth:admin-api, read-only and cross-tenant
GET   /api/admin/v1/returns                               returns.show
GET   /api/admin/v1/returns/{return}                      returns.show
```

**Not implemented:** there is no returns export endpoint and no
`returns.export` permission — the ACL key listed above is aspirational.
`return-policy` is **GET only**; the window comes from the tenant settings row. Tenants without a configured
window fall back to `orderreturn.return_window_days` (default 14).

## Events

> **Planned, not built.** The module ships an `EventServiceProvider` but no
> `App/Events/` classes and no listeners; none of the rows below fire today.
> The status-change audit that *is* live is the `return_status_history`
> table, written on every transition by `ReturnService::transition()`.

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
3. **Restocking / cancellation fee policy — deferred, not rejected.** The MVP
   refunds the full inspected line value. A fee policy is a real e-commerce
   need (remorse returns, late cancellations, opened goods), and the shape it
   would take is well established: a policy service that, given the return
   reason and the elapsed time since a reference date, returns a
   `{rule, refundable_ratio}` pair which the refund amount is scaled by.
   Prior art worth copying: the Edge platform's `CancellationPolicy::compute()`
   prices cancellations in **working days** before a reference date, excluding
   per-site configured weekend days, in tiers (≥4 days → 100%, 3 days → 90%,
   ≤2 days → 0%), and applies the ratio to **the cancelled scope only** — so a
   partial cancellation pays its own tier rather than re-charging the whole
   order. Two design points from that implementation are worth keeping if this
   is built: the ratio must scale non-money side effects (loyalty points, gift
   card value) by the same factor as the cash, and the fee should be an
   explicit, previewable number rather than an implicit delta the customer
   discovers after the fact.
   Blocking questions before this can be specced: is the fee per tenant, per
   category, or per reason code; is the reference date delivery or request; and
   does the fee reduce the refund or become a separate charge line (the latter
   needs the Invoice module — see [invoice.md](invoice.md)).

## Tenancy Ownership (Feature 077)

Return requests and status history are `T`; items and shipments are `P→T` through the return request.
