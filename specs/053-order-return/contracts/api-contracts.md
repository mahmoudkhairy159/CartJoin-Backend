# API Contract: OrderReturn Module — Implementation

> **Rebuilt 2026-08-04.** Adds the reverse-logistics endpoint (REQ-053-012),
> the inspection payload on `mark-received`, and pins every permission key.

Envelope is always `App\Traits\ApiResponseTrait`'s
`{data, success, statusCode, message}`. Cross-tenant / cross-vendor reads
return **404**.

## User surface (`api/user/v1`) — guard `auth:user-api`

| Route | Body | Description |
|---|---|---|
| `GET /orders/{order}/return-eligibility` | — | Eligibility verdict for the whole order, per-line reason codes |
| `POST /orders/{order}/returns/preview` | `{lines:[{order_item_id, quantity}]}` | Eligibility + the refund that would result. No writes |
| `POST /orders/{order}/returns` | `{lines:[…], reason?, notes?}` | Create a `pending` return |
| `GET /returns` | — | Own returns |
| `GET /returns/{return}` | — | Own return with items + shipments |
| `POST /returns/{return}/shipment` | `{carrier, tracking_number, tracking_url?, shipped_at?}` | Reverse-logistics tracking; only while `approved` |

Order ownership is checked through `OrderServiceInterface::findOneForUser()`;
`tenant_id` and `user_id` come from the JWT claim, never the body.

## Tenant surface (`api/tenant/v1`) — guard `auth:tenant-api`

| Route | Permission | Body | Description |
|---|---|---|---|
| `GET /returns` | `returns.show` | — | All tenant returns, filterable |
| `GET /returns/{return}` | `returns.show` | — | Detail incl. items, shipments, status history |
| `PUT /returns/{return}` | `returns.update` | `{notes?}` | Internal notes only — never status |
| `POST /returns/{return}/approve` | `returns.approve` | `{comment?}` | The only path to `approved` |
| `POST /returns/{return}/reject` | `returns.reject` | `{reason}` | required reason |
| `POST /returns/{return}/mark-received` | `returns.mark_received` | `{items:[{return_item_id, quantity_received, condition, restock}]}` | Records inspection and moves to `received` |
| `POST /returns/{return}/restock` | `returns.restock` | — | Restocks qualifying lines via Inventory; idempotent |
| `POST /returns/{return}/refund` | `returns.refund` | `{method}` **only — no `amount`** | Delegates to `052`; may produce `manual_pending` legs, surfaced on the resource |
| `GET /return-policy` | `return_policy.manage` | — | Current `return_window_days` |

An `amount` key on the refund request is **rejected** (`prohibited`), not
ignored — silence would let a client believe it was honoured.

## Vendor surface (`api/vendor/v1`) — guard `auth:vendor-api` + `ResolveVendorTenantMiddleware`

| Route | Permission | Body | Description |
|---|---|---|---|
| `GET /returns` | `returns.show` | — | Returns touching own lines only |
| `GET /returns/{return}` | `returns.show` | — | Own lines only, never a competitor's |
| `POST /returns/{return}/inspect` | `returns.inspect` | `{items:[{return_item_id, condition, restock, vendor_recommendation?, inspection_notes?}]}` | Advisory — never writes `ReturnRequest.status` |

## Admin surface (`api/admin/v1`) — guard `auth:admin-api`

| Route | Permission | Description |
|---|---|---|
| `GET /returns` | `returns.show` | Cross-tenant read-only |
| `GET /returns/{return}` | `returns.show` | Cross-tenant read-only detail |

## Response shapes

- `ReturnRequestResource` — `id, return_number, order_id, status, status_label, reason, notes, refund_method, refund_method_label, approved_at, rejected_at, rejection_reason, received_at, restocked_at, refunded_at, items[], shipments[], status_history[]` (history on Tenant/Admin only).
- `ReturnItemResource` — `order_item_id, variant_id, quantity_requested, quantity_received, condition(+label), restock, vendor_recommendation(+label), inspection_notes, inspected_at, restocked_at`.
- `ReturnEligibilityResource` — `{eligible, delivered_at, window_days, expires_at, lines:[{order_item_id, eligible, reason}]}` with reason codes `order_not_delivered`, `window_expired`, `product_not_returnable`, `line_not_in_order`, `quantity_exceeds_available`, `order_not_paid`.
- `ReturnPreviewResource` — `{eligibility: …, refund: <052's preview payload>}`; the `refund` key is absent when ineligible.
- Vendor resources omit customer PII and expose only the caller's own lines.
