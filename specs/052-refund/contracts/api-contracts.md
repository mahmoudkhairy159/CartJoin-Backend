# API Contract: Refund Module — Implementation

> **Amended 2026-08-03** (see `spec.md` § Revision History). Routes added:
> refund preview, manual settlement.

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /orders/{order}/refunds/preview` | `tenantPermission:refunds.show` | **NEW** — `{items[]}` → per-line refundable balance, total refundable, the payments that would be drawn on, and which legs would settle manually. **No mutation, no retained locks.** Produced by the same code path `initiate()` uses, so a preview and the refund cannot disagree |
| `POST /orders/{order}/refunds` | `tenantPermission:refunds.create` | `{items[], reason, method: gateway\|wallet}`. May produce **more than one** `Refund` row when the order was paid by more than one payment (REQ-052-006) |
| `GET /refunds` | `tenantPermission:refunds.show` | List own-tenant refunds. Filterable by `status` so `manual_pending` can serve as an ops work queue |
| `GET /refunds/{refund}` | `tenantPermission:refunds.show` | View one — 404 if cross-tenant |
| `POST /refunds/{refund}/settle` | `tenantPermission:refunds.settle` | **NEW** — `manual_pending → succeeded`. Persists `settled_at` + `settled_by`. 422 if the refund is not `manual_pending`; concurrent calls settle exactly once |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /refunds` | `vendorPermission:refunds.show` | Read-only — own order items, current tenant only |

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `GET /orders/{order}/refunds` | Own refunds, read-only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /refunds` | `permission:refunds.show` | Cross-tenant read-only oversight |

## Internal integration — Payment's webhook pipeline (not a new route)

Per research.md's webhook-reuse decision: **online** refund state changes flow
through `Modules\Payment`'s existing `ProcessPaymentWebhookJob`, which calls
`RefundServiceInterface::markSucceeded()`/`markFailed()` when it recognizes a
`refund.*` event type. `Modules/Refund` does not add a second `/webhooks/*`
route.

Manual refunds never reach this pipeline — there is no external event source.
They are closed by the `settle` endpoint above.

## Internal contracts consumed from Payment (051)

| Method | Why Refund needs it |
|---|---|
| `PaymentGatewayInterface::capabilities()` | Decides whether a leg is dispatched online or committed `manual_pending` — Refund never compares provider-name strings |
| `PaymentGatewayInterface::refund(txnId, cents, idempotencyKey)` | Online dispatch |
| `payments.refunded_amount` / `refunded_at` | Cache Refund maintains (REQ-052-006 step 5) |

## Internal contract exposed to OrderReturn (053)

| Method | Consumer |
|---|---|
| `RefundServiceInterface::preview()` | `053`'s own return preview composes this rather than recomputing refund math |
| `RefundServiceInterface::initiate()` | `053`'s refund-trigger step, using **inspected** quantities |

## Response shape

`RefundResource` exposes `status`/`amount`/`reason`/`method`/`settled_at`/
`settled_by`/timestamps and nested `items[]` (each carrying `amount` and
`tax_amount` separately); never raw gateway payloads (those stay in
`RefundEvent`, which is not directly serialized to any Resource in this MVP).

`RefundPreviewResource` exposes `lines[] {order_item_id, refundable_amount,
refundable_qty}`, `total_refundable`, and `legs[] {payment_id, amount,
settlement: online|manual}` — no ids or amounts a caller could not already see
on the order.
