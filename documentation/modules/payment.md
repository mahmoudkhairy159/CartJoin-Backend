# Payment Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Payment`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, public (webhooks only)
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php` (webhooks)
**Priority**: P1 — required for order confirmation flow

## Responsibility

Manages payment gateway configuration per tenant, payment intent creation,
transaction records, webhook event processing, and refund initiation. All
payment state is driven by provider webhooks — never by redirect callbacks.
Sensitive payment credentials (card numbers, bank details) are never stored;
only provider references, statuses, and raw webhook payloads are kept.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `PaymentGateway` | `payment_gateways` | `tenant_id`, `provider`, `label`, `is_active`, `config` (JSON, encrypted), `sort_order` |
| `PaymentIntent` | `payment_intents` | `tenant_id`, `order_id`, `provider`, `provider_intent_id`, `amount`, `currency_id` (FK→currencies), `status`, `client_secret_reference`, `metadata`, `expires_at` |
| `Payment` | `payments` | `tenant_id`, `order_id`, `payment_intent_id`, `provider`, `provider_transaction_id`, `amount`, `currency_id` (FK→currencies), `status`, `paid_at`, `metadata` |
| `PaymentEvent` | `payment_events` | `tenant_id`, `provider`, `event_type`, `provider_event_id`, `payload` (JSON), `processed`, `processed_at`, `idempotency_key` |
| `Refund` | `refunds` | `tenant_id`, `payment_id`, `order_id`, `provider_refund_id`, `amount`, `currency_id` (FK→currencies), `reason`, `status`, `initiated_by_id`, `initiated_by_type` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PaymentServiceInterface` | `PaymentService` |
| `PaymentGatewayInterface` | `CodGateway`, `StripeGateway`, `TapGateway`, `PaymobGateway` |
| `RefundServiceInterface` | `RefundService` |

### Key Service Methods — PaymentService
- `createIntent(Order $order, string $provider): PaymentIntentResult`
- `handleWebhook(Request $request, string $provider): void`
- `getActiveMethods(int $tenantId): Collection`

### Key Service Methods — RefundService
- `initiate(Payment $payment, float $amount, string $reason, $actor): Refund`
- `processWebhookRefund(PaymentEvent $event): void`

### PaymentGatewayInterface (all drivers implement)
```php
createIntent(PaymentIntentDTO $dto): PaymentIntentResult
confirmPayment(string $providerIntentId): PaymentResult
refund(string $providerTransactionId, int $amountCents): RefundResult
handleWebhook(Request $request): WebhookEvent
verifyWebhookSignature(Request $request): bool
```

## Webhook Processing Flow

```
POST /webhooks/{provider}
  → VerifyWebhookSignatureMiddleware   (403 if invalid)
  → Store raw event in payment_events (idempotency_key = provider_event_id)
  → If duplicate idempotency_key → return 200, skip
  → dispatch ProcessPaymentWebhookJob (queue: critical)
  → Return 200 immediately

ProcessPaymentWebhookJob:
  → Parse event_type
  → payment.succeeded → update intent/payment/order, fire OrderConfirmed
  → payment.failed    → update order, release inventory, fire OrderPaymentFailed
  → refund.succeeded  → update refund/order, fire RefundProcessed
```

## Webhook Security

- Signature verified using provider-specific HMAC (e.g. Stripe `Stripe-Signature` header)
- `payment_events.idempotency_key` has `UNIQUE` constraint — prevents double-processing
- Webhook endpoint rate-limited: `throttle:500,1`
- `ProcessPaymentWebhookJob` retries 3× with backoff; dead-letter after final failure
- `RetryFailedPaymentWebhooksJob` runs every 5 minutes for unprocessed events

## Credential Security

`payment_gateways.config` stores gateway credentials as encrypted JSON:
```php
// Store: Crypt::encrypt(json_encode($credentials))
// Read:  json_decode(Crypt::decrypt($gateway->config))
```
Never store raw API keys or webhook secrets in plain text.

## ACL Permission Keys (`config/acl.php`)

```
payments.gateways.manage
payments.transactions.show
payments.refund.initiate
payments.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/payments            (cross-tenant)
GET              /api/admin/payments/{payment}

// Tenant admin surface
GET|POST         /api/tenant/payment-gateways
GET|PUT|DELETE   /api/tenant/payment-gateways/{gateway}
GET              /api/tenant/payments
GET              /api/tenant/payments/{payment}
POST             /api/tenant/payments/{payment}/refund  { amount, reason }
GET              /api/tenant/refunds

// user surface
GET              /api/user/payment/methods           (active gateways for current tenant)
POST             /api/user/orders/{order}/pay        { payment_gateway }

// Webhook surface (public, signature-verified)
POST             /webhooks/stripe
POST             /webhooks/paypal
POST             /webhooks/tap
POST             /webhooks/paymob
```

## Payment Status Reference

| `payments.status` | Meaning |
|---|---|
| `pending` | Intent created, payment not yet confirmed |
| `paid` | Payment confirmed by webhook |
| `failed` | Payment failed — no charge |
| `refunded` | Full refund processed |
| `partial_refund` | Partial refund processed |

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `RetryFailedPaymentWebhooksJob` | Every 5 minutes | Re-dispatch unprocessed `payment_events` |

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `PaymentSucceeded` | Webhook confirms payment | Handled internally — triggers `OrderConfirmed` |
| `PaymentFailed` | Webhook reports failure | Handled internally — triggers `OrderPaymentFailed` |
| `RefundInitiated` | Refund submitted to provider | — |
| `RefundProcessed` | Refund webhook confirmed | Notify User (email) |

## Database Tables

### `payment_gateways`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | enum(stripe, paypal, tap, paymob, cod, bank_transfer) | default `cod` |
| `label` | varchar | — |
| `is_active` | tinyint unsigned | default `1` |
| `config` | json | nullable; encrypted credentials |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, provider)`. Indexes: `INDEX(tenant_id, is_active)`

---

### `payment_intents`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | — |
| `provider` | varchar | — |
| `provider_intent_id` | varchar | nullable |
| `amount` | decimal(12,2) | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(pending, requires_action, processing, succeeded, failed, cancelled) | default `pending` |
| `client_secret_reference` | varchar | nullable |
| `metadata` | json | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(provider, provider_intent_id)`

---

### `payments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | — |
| `payment_intent_id` | bigint unsigned | nullable |
| `provider` | varchar | — |
| `provider_transaction_id` | varchar | — |
| `amount` | decimal(12,2) | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(pending, paid, failed, refunded, partial_refund) | default `pending` |
| `paid_at` | timestamp | nullable |
| `metadata` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(provider, provider_transaction_id)`. Indexes: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, status)`

---

### `payment_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | varchar | — |
| `event_type` | varchar | — |
| `provider_event_id` | varchar | nullable |
| `payload` | json | — |
| `processed` | tinyint unsigned | default `0` |
| `processed_at` | timestamp | nullable |
| `idempotency_key` | varchar | unique |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, provider, event_type)`, `INDEX(processed)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Order`, `Notification`

---

## Payment — Business Feature Brief

### Problem & outcome

Money movement must be webhook-truthful, idempotent, and auditable — redirect callbacks are spoofable, and a marketplace adds split/settlement complexity. Outcome: gateway-abstracted payment intents whose state changes **only** via signature-verified webhooks, with idempotent processing and refund plumbing.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Initiate payment for own order; view own payment status | Own orders |
| Tenant Admin | `auth:tenant-api` | Configure gateway credentials (encrypted), view payments, initiate refunds | Own tenant |
| Vendor Admin | `auth:vendor-api` | View payment state of own sub-orders (read-only) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Webhook health, cross-tenant payment ops | All tenants |

### User stories (MVP)

- As a **buyer**, I want payment status to reflect gateway truth, so that a spoofed redirect can't mark my order paid.
  - Acceptance: redirect/return URLs only render UI; state transitions happen exclusively in the webhook handler after signature verification; unverifiable payloads → 400 + alert, never processed.
- As the **system**, I want idempotent webhook processing, so that replays/duplicates never double-capture.
  - Acceptance: `(gateway, event_id)` unique constraint; replay returns 200 no-op.
- As a **tenant admin**, I want gateway credentials stored encrypted and never echoed, so that a leaked DB dump doesn't leak keys.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — one charge covers a split order; captured amount is allocated per sub-order for Commission/Settlement; refunds may be per sub-order (partial against one capture).
- **Vendor on multiple tenants** — vendors never touch gateway config; payouts are SettlementPayout's concern.

### Notifications & audit

Notify buyer on capture/failure/refund; tenant admin on gateway errors and webhook signature failures. Audit: every state transition with gateway payload reference (redacted), every credential change.

### KPIs / reports

Auth→capture success rate, webhook failure/replay counts, time-to-capture, refund latency.

### Risks & edge cases

Webhook out-of-order delivery (state machine tolerates late `authorized` after `captured` as no-op); partial capture support per gateway; currency mismatch between order and gateway account (block at initiation); orphan payments (webhook for unknown order → quarantine queue, alert).

### Open decisions

1. First gateway(s) to implement (Stripe? regional PSP e.g. Paymob/Tap?).
2. Platform-level master merchant vs. per-tenant gateway accounts (deeply affects settlement).
3. COD (cash on delivery) as a pseudo-gateway in MVP?
