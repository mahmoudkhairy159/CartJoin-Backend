# API Contract: OrderReturn Module — Implementation

> **Amended 2026-08-03** (see `spec.md` § Revision History): return preview
> added; the refund action no longer accepts an `amount`.

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `GET /orders/{order}/return-eligibility` | Eligibility check with specific reason |
| `POST /orders/{order}/returns/preview` | **NEW** — `{items[]}` → eligibility verdict + the refund that would result, composed from `052`'s `RefundServiceInterface::preview()`. No mutation, creates no `ReturnRequest` |
| `POST /orders/{order}/returns` | Create a return request |
| `GET /returns` | List own returns |
| `GET /returns/{return}` | Show own return |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /returns` | `tenantPermission:returns.show` | List all tenant returns |
| `GET\|PUT /returns/{return}` | `tenantPermission:returns.show` | View/update — 404 if cross-tenant |
| `POST /returns/{return}/approve` | `tenantPermission:returns.approve` | Authoritative — the only action that writes `status = approved` |
| `POST /returns/{return}/reject` | `tenantPermission:returns.reject` | `{reason}` |
| `POST /returns/{return}/mark-received` | `tenantPermission:returns.mark_received` | — |
| `POST /returns/{return}/restock` | `tenantPermission:returns.restock` | Calls Inventory directly |
| `POST /returns/{return}/refund` | `tenantPermission:returns.refund` | `{method}` **only — no `amount`** (REQ-053-005, rewritten). Passes the inspected lines and quantities to `052`'s `RefundServiceInterface::initiate()`, which derives the money, selects the payments, and validates headroom. May yield a `manual_pending` refund when the order was paid by a manual gateway — the return then reaches `refunded` only once that refund is settled |
| `GET\|PUT /return-policy` | `tenantPermission:return_policy.manage` | Manage `return_window_days` (interim config, per REQ-053-006) |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /returns` | `vendorPermission:returns.show` | Own order items only |
| `POST /returns/{return}/inspect` | `vendorPermission:returns.inspect` | Sets `ReturnItem.condition`/`restock` + advisory recommendation — never `ReturnRequest.status` directly (per Clarifications) |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /returns` | `permission:returns.show` | Cross-tenant read-only oversight |

## Response shape

`ReturnRequestResource` exposes `status`/`reason`/`refund_method`/
timestamps and nested `items[]`/`shipment`. Vendor's resource additionally
exposes the advisory recommendation field so the Tenant Admin's own view
(and the vendor's own view of their own recommendation) stays consistent.
