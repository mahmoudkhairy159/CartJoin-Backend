# API Contract: Refund Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /orders/{order}/refunds` | `tenantPermission:refunds.create` | `{items[], reason, method: gateway\|wallet}` |
| `GET /refunds` | `tenantPermission:refunds.show` | List own-tenant refunds |
| `GET /refunds/{refund}` | `tenantPermission:refunds.show` | View one — 404 if cross-tenant |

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

Per research.md's webhook-reuse decision: refund state changes flow through
`Modules\Payment`'s existing `ProcessPaymentWebhookJob`, which calls
`RefundServiceInterface::markSucceeded()`/`markFailed()` when it recognizes a
`refund.*` event type. `Modules/Refund` does not add a second
`/webhooks/*` route.

## Response shape

`RefundResource` exposes `status`/`amount`/`reason`/`method`/timestamps and
nested `items[]`; never raw gateway payloads (those stay in `RefundEvent`,
which is not directly serialized to any Resource in this MVP).
