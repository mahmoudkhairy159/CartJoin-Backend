# API Contract: Payment Module — Implementation

> **Amended 2026-08-03** for the two-gateway-kind scope (see `spec.md`
> § Revision History). Routes added: manual-capture approve/reject (tenant),
> proof upload (user). The `POST /webhooks/cod` route below is **removed** —
> see the note at the end of the webhook section.

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /payment-gateways` | `tenantPermission:payments.gateways.manage` | List/create own-tenant gateway config |
| `GET\|PUT\|DELETE /payment-gateways/{gateway}` | `tenantPermission:payments.gateways.manage` | Manage — never returns credentials |
| `GET /payments` | `tenantPermission:payments.transactions.show` | List own-tenant transactions |
| `GET /payments/{payment}` | `tenantPermission:payments.transactions.show` | View one — 404 if cross-tenant |
| `POST /payments/{payment}/approve` | `tenantPermission:payments.capture.confirm` | **NEW** — manual gateways only. Confirms capture, writes `confirmed_by`, sets `paid_at`, fires `PaymentSucceeded`. 422 if the payment's gateway kind is `online`; idempotent no-op if already `paid` |
| `POST /payments/{payment}/reject` | `tenantPermission:payments.capture.confirm` | **NEW** — `{ reason }` (required). Returns the payment to `awaiting_confirmation`, clears `proof_path`, fires `ManualCaptureRejected`. No second payment row is created |

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `GET /payment/methods` | Active gateways for the current tenant workspace. Each entry carries its `kind` so the client knows whether to expect a redirect or a proof-upload step |
| `POST /orders/{order}/pay` | Initiate payment — internally calls `PaymentInitiatorInterface::initiate()`. Online → `{ redirect_url }`; manual → `{ payment_id, status: awaiting_confirmation }`, no redirect |
| `POST /payments/{payment}/proof` | **NEW** — multipart, bank transfer only. 422 for any other provider. Stores to a private disk, moves the payment to `pending_approval`. Ownership-checked against the requesting user |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /payments` | `permission:payments.transactions.show` | Cross-tenant read-only list |
| `GET /payments/{payment}` | `permission:payments.transactions.show` | Cross-tenant read-only detail |

## Webhook surface — NEW, public

| Route | Trust boundary | Description |
|---|---|---|
| `POST /api/webhooks/payments/paymob` | Paymob HMAC signature, compared with `hash_equals` | Verifies, stores raw event, dedupes on `idempotency_key`, dispatches `ProcessPaymentWebhookJob`, returns 200 |

> **`POST /webhooks/cod` is removed.** The original contract defined it with an
> "always-true" signature check, which is a trust boundary that verifies
> nothing — any unauthenticated caller could have marked a COD order paid.
> Manual gateways have no external event source at all, so they get no webhook
> route; their capture is confirmed by the authenticated tenant-admin
> approve/reject endpoints above (REQ-051-006).

## Internal contracts

| Method | Consumer | Implementation |
|---|---|---|
| `PaymentInitiatorInterface::initiate(Order $order): PaymentInitiationResult` | `Modules\Order\App\Services\CheckoutService` (already exists per 050) | `Modules\Payment\App\Services\PaymentService` (NEW — this spec) |
| `PaymentGatewayInterface::capabilities(): GatewayCapabilities` | `PaymentService`, and `Modules\Refund` (052) to decide whether a refund leg is online or `manual_pending` | Each driver |
| `PaymentGatewayInterface::refund(string $txnId, int $cents, string $idempotencyKey): RefundResult` | `Modules\Refund` (052) | `PaymobGateway` (real); manual drivers return a "settle out-of-band" result rather than throwing |

## Response shape

`PaymentGatewayResource` never includes `config` or any credential field —
only `id`/`provider`/`kind`/`label`/`is_active`/`sort_order`. `PaymentResource`
exposes `status`/`amount`/`currency`/`paid_at`/`provider`/`refunded_amount` —
never raw webhook payloads, never `proof_path` as a resolvable public URL
(proof is served, if at all, through a signed temporary URL scoped to the
owning user or a permitted tenant admin).

Tenant payment lists include the recorded `currency.code` alongside the decimal `amount`.
