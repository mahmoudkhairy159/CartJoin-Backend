# Payment Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Payment Architecture

```mermaid
flowchart TD
  A[Order created status=pending] --> B[POST /api/user/orders/{order}/pay]
  B --> C[PaymentService::createIntent]
  C --> D[PaymentGatewayFactory::driver provider]
  D --> E[Gateway::createIntent]
  E --> F[Store payment_intent status=pending]
  F --> G[Return provider data to frontend]
  G --> H{Provider type}
  H -->|Stripe| I[Frontend confirms with client_secret via stripe.js]
  H -->|Redirect gateway| J[Frontend redirects to hosted payment page]
  H -->|COD| K[Order immediately confirmed, no external step]
  I --> L[Provider sends webhook]
  J --> L
  L --> M[POST /webhooks/{provider}]
  M --> N[VerifyWebhookSignature middleware]
  N -->|invalid signature| ERR[403 — reject]
  N -->|valid| O[Store raw event in payment_events]
  O --> P{Duplicate idempotency_key?}
  P -->|yes| Q[Return 200 — skip processing]
  P -->|no| R[Dispatch ProcessPaymentWebhookJob]
  R --> S[Return 200 immediately]
  S --> T[Job processes async on critical queue]
  T --> U{event_type}
  U -->|payment.succeeded| V[Update payment + order → confirmed]
  U -->|payment.failed| W[Release inventory + cancel coupon + update order]
  U -->|refund.succeeded| X[Update refund + order payment_status]
```

## Gateway Abstraction

Every payment provider implements `PaymentGatewayInterface`:

```php
interface PaymentGatewayInterface
{
    public function createIntent(PaymentIntentDTO $dto): PaymentIntentResult;
    public function confirmPayment(string $providerIntentId): PaymentResult;
    public function refund(string $providerTransactionId, int $amountCents): RefundResult;
    public function handleWebhook(Request $request): WebhookEvent;
    public function verifyWebhookSignature(Request $request): bool;
}
```

Implementations:
- `CodGateway` — no external call; order auto-confirmed (payment collected on delivery)
- `StripeGateway` — Stripe Payment Intents API
- `TapGateway` — Tap Payments (MENA)
- `PaymobGateway` — Paymob (Egypt/MENA)
- `PayPalGateway` — PayPal Orders API

Gateway selected via `PaymentGatewayFactory::driver($tenant->paymentGateway->provider)`.

## Credential Security

Gateway credentials stored in `payment_gateways.config` (JSON) must be **encrypted**
using `Crypt::encrypt()` before storage and decrypted at runtime. Never store
raw API keys in the database in plain text.

## Webhook Security

1. Signature verified before any processing — reject with 403 if invalid
2. Raw event stored in `payment_events` immediately (before async processing)
3. `idempotency_key = provider_event_id` — UNIQUE constraint prevents double-processing
4. Webhook endpoint is unauthenticated but rate-limited (`throttle:500,1`)
5. Webhook endpoint returns 200 immediately after storing event and dispatching job

## Refund Workflow

```
POST /api/tenant/payments/{payment}/refund  { amount, reason }
  → RefundService::initiate($payment, $amount, $reason)
  → Validate: payment.status = paid
  → Validate: amount ≤ paid_amount - already_refunded_amount
  → Create refunds record status=pending
  → Call Gateway::refund(provider_transaction_id, amount_cents)
  → Store provider refund reference
  → Await refund.succeeded webhook
  → Update refund.status = succeeded
  → Update order.payment_status = refunded or partial_refund
  → Fire RefundProcessed event → email to User
```

## COD (Cash on Delivery) Special Case

```
order.payment_status = cod_pending   (set at order creation)
  ↓
Tenant admin marks delivery confirmed
  ↓
PATCH /api/tenant/orders/{order}/mark-delivered
  ↓
order.payment_status = paid
order.status = delivered
Fire OrderDelivered event
```

No payment_intent or webhook involved.

## Failed Webhook Recovery

The `RetryFailedPaymentWebhooksJob` runs every 5 minutes:
- Queries `payment_events WHERE processed = false AND created_at < NOW() - 5min`
- Re-dispatches `ProcessPaymentWebhookJob` for each
- After 3 failures: flag for manual review, alert platform admin

## Payment Status Reference

| `payment_status` on Order | Meaning |
|---|---|
| `pending` | Payment not yet initiated |
| `cod_pending` | COD order awaiting delivery confirmation |
| `paid` | Payment confirmed |
| `failed` | Payment failed — no charge |
| `refunded` | Full refund processed |
| `partial_refund` | Partial refund processed |
