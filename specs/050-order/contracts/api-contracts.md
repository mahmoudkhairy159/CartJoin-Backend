# API Contract: Order Module — Implementation

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `POST /checkout` | 8-step checkout orchestration; requires `Idempotency-Key` header |
| `GET /orders` | List own orders |
| `GET /orders/{order}` | Show own order (404 if not owned) |
| `POST /orders/{order}/cancel` | Cancel own order (only `pending`/`confirmed`) |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /orders` | `tenantPermission:orders.show` | List all tenant orders |
| `GET\|PUT /orders/{order}` | `tenantPermission:orders.show`/`orders.update_status` | View/update status (404 if cross-tenant) |
| `POST /orders/{order}/cancel` | `tenantPermission:orders.cancel` | Cancel — allowed at any pre-`delivered` status |
| `POST /orders/{order}/notes` | `tenantPermission:orders.add_note` | Add internal/external note |
| `GET /orders/export` | `tenantPermission:orders.export` | Queued export, returns job id |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /orders` | `vendorPermission:orders.show` | List own order items only, PII-redacted |
| `GET /orders/{order}` | `vendorPermission:orders.show` | Show — 404 if no owned items in this order/tenant |
| `PUT /orders/{order}/status` | `vendorPermission:orders.update_status` | Advance fulfillment forward only — never cancel past `processing` |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /orders` | `permission:orders.show` | Cross-tenant read-only list |
| `GET /orders/{order}` | `permission:orders.show` | Cross-tenant read-only detail |

## Internal contract — `PaymentInitiatorInterface` (consumer-owned, NEW)

| Method | Consumer | Producer (future) |
|---|---|---|
| `initiate(Order $order): PaymentInitiationResult` | `Modules\Order\App\Services\CheckoutService` | `051-payment`'s `PaymentService` |

## Response shape

New resources across 4 surfaces. Vendor's `OrderResource`/`OrderItemResource`
never include `email`/`phone` fields (REQ-050-006) — this is a structural
omission in the Vendor resource class itself, not a conditional redaction.
