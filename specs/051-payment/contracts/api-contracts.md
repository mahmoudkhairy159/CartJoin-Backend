# API Contract: Payment Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /payment-gateways` | `tenantPermission:payments.gateways.manage` | List/create own-tenant gateway config |
| `GET\|PUT\|DELETE /payment-gateways/{gateway}` | `tenantPermission:payments.gateways.manage` | Manage — never returns credentials |
| `GET /payments` | `tenantPermission:payments.transactions.show` | List own-tenant transactions |
| `GET /payments/{payment}` | `tenantPermission:payments.transactions.show` | View one — 404 if cross-tenant |

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `GET /payment/methods` | Active gateways for the current tenant workspace |
| `POST /orders/{order}/pay` | Initiate payment — internally calls `PaymentInitiatorInterface::initiate()` |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /payments` | `permission:payments.transactions.show` | Cross-tenant read-only list |
| `GET /payments/{payment}` | `permission:payments.transactions.show` | Cross-tenant read-only detail |

## Webhook surface (`webhooks/{provider}`) — NEW, public

| Route | Trust boundary | Description |
|---|---|---|
| `POST /webhooks/cod` | Signature (always-true for COD per Clarifications, since COD has no external source) | Ingests, dedupes, dispatches `ProcessPaymentWebhookJob` |

## Internal contract — `PaymentInitiatorInterface` (binding, not new)

| Method | Consumer | Implementation |
|---|---|---|
| `initiate(Order $order): PaymentInitiationResult` | `Modules\Order\App\Services\CheckoutService` (already exists per 050) | `Modules\Payment\App\Services\PaymentService` (NEW — this spec) |

## Response shape

`PaymentGatewayResource` never includes `config` or any credential field —
only `id`/`provider`/`label`/`is_active`/`sort_order`. `PaymentResource`
exposes `status`/`amount`/`currency`/`paid_at`/`provider` — never raw
webhook payloads.
