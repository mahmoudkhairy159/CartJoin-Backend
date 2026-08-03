# Payment Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — gateway configuration (COD, bank transfer, Paymob), webhook-driven state transitions, idempotent event processing, manual capture (approve/reject/proof upload), zero-total settlement via `system_credit`, and the four-surface API (admin/tenant/user/webhook) are built. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Payment`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, public (webhooks only)
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`, `webhook.php` (`POST /api/webhooks/payments/{provider}` — public, HMAC signature is the trust boundary)
**Priority**: P1 — required for order confirmation flow

## Responsibility

Manages payment gateway configuration per tenant, payment intent creation,
transaction records, webhook event processing, and offline/manual capture
confirmation. For **online** gateways all payment state is driven by
signature-verified provider webhooks — never by redirect callbacks. For
**manual** gateways (COD, bank transfer) there is no webhook at all; capture is
confirmed by an authenticated Tenant Admin action, which is the trust boundary
in place of a signature. Sensitive payment credentials (card numbers, bank
details) are never stored; only provider references, statuses, uploaded proof
paths, and raw webhook payloads are kept.

Refund *records* live in `Modules/Refund` — see
[refund.md](refund.md). This module owns the `Payment` those refunds are
allocated against, and the gateway driver that executes (or cannot execute)
them.

> **Planned:** a first-class invoice/credit-note document layer is designed but
> not built. See [invoice.md](invoice.md) (module `Invoice`, spec `076-invoice`,
> Tier 8 — Finance). Nothing in this module blocks it; the forward-compatible
> hooks are noted in that doc.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `PaymentGateway` | `payment_gateways` | `tenant_id`, `provider`, `label`, `is_active`, `config` (JSON, encrypted), `sort_order` |
| `PaymentIntent` | `payment_intents` | `tenant_id`, `order_id`, `provider`, `provider_intent_id`, `amount`, `currency_id` (FK→currencies), `status`, `client_secret_reference`, `metadata`, `expires_at` |
| `Payment` | `payments` | `tenant_id`, `order_id`, `payment_intent_id`, `provider`, `provider_transaction_id`, `amount`, `currency_id` (FK→currencies), `status`, `paid_at`, `refunded_amount`, `refunded_at`, `proof_path`, `confirmed_by_id`/`confirmed_by_type`, `metadata` |
| `PaymentEvent` | `payment_events` | `tenant_id`, `provider`, `event_type`, `provider_event_id`, `payload` (JSON), `processed`, `processed_at`, `idempotency_key` |

## Gateway Capability Matrix

Every driver declares its capabilities; `PaymentService` branches on them rather
than on hard-coded provider names.

| Provider | Kind | Capture confirmed by | Payment proof | Partial refund | Refund path |
|---|---|---|---|---|---|
| `cod` | manual | Tenant Admin marks collected (typically at delivery) | — | n/a (no captured funds until collection) | `manual_pending` → admin settle |
| `bank_transfer` | manual | Customer uploads proof → Tenant Admin approves/rejects | Yes (`proof_path`) | n/a | `manual_pending` → admin settle |
| `paymob` | online | Signature-verified webhook | — | Yes | Gateway API call → webhook confirms |
| `system_credit` | system-only | Created internally, already captured | — | No | Not refundable via gateway |

- `system_credit` is **not selectable** by a customer or configurable by a
  Tenant Admin. It exists solely to settle zero-total orders (see below), and
  is labelled distinctly so a `0.00` capture is never mistaken for a real COD
  collection in reporting.
- Stripe and Tap remain deferred; adding them requires a new driver class only —
  no change to `PaymentService`, the contract, or the payment schema.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PaymentServiceInterface` | `PaymentService` |
| `PaymentGatewayInterface` | `CodGateway`, `BankTransferGateway`, `PaymobGateway` (deferred: `StripeGateway`, `TapGateway`) |

### Key Service Methods — PaymentService
- `createIntent(Order $order, string $provider): PaymentIntentResult`
- `handleWebhook(Request $request, string $provider): void`
- `getActiveMethods(int $tenantId): Collection`
- `uploadProof(Payment $payment, UploadedFile $file): Payment` — bank transfer only
- `approveManualCapture(Payment $payment, $actor): Payment` — manual gateways only
- `rejectManualCapture(Payment $payment, $actor, string $reason): Payment`
- `ensureZeroTotalSettlement(Order $order): ?Payment`

### PaymentGatewayInterface (all drivers implement)
```php
capabilities(): GatewayCapabilities   // kind, supportsWebhook, supportsPartialRefund, requiresProof
supportedCurrencies(): array          // [] means "any" (manual gateways)
createIntent(PaymentGateway $gateway, array $payload): array
confirmPayment(PaymentGateway $gateway, string $providerIntentId): void
refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
handleWebhook(array $payload): array
verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
```

Every method that can touch a provider takes the `PaymentGateway` row, because
credentials are **per tenant** (Resolved decision #2). `verifyWebhookSignature`
is no exception: the shared secret is read from that tenant's encrypted
`config`, never from a platform-wide config key, so one tenant's secret can
never validate another tenant's webhook.

A **manual** driver returns `kind: manual` from `capabilities()`, and its
`createIntent()` produces an immediately-recorded `awaiting_confirmation`
payment with no redirect URL. Its `refund()` never contacts anything — it
signals that the refund must be settled out-of-band, which is what puts the
refund row in `manual_pending` (see [refund.md](refund.md)).

## Manual (Offline) Capture Lifecycle

Applies to `cod` and `bank_transfer`. There is no webhook, so the state machine
is driven by explicit admin action:

```
createIntent()
  → payment: awaiting_confirmation        (order stays pending)
  ↓
  bank_transfer only: customer uploads proof
  → payment: pending_approval
  ↓
  Tenant Admin approves                   Tenant Admin rejects
  → payment: paid                         → payment: awaiting_confirmation
    order.payment_status = paid             (proof cleared, customer may re-upload)
    order → confirmed
```

- `confirmed_by_id`/`confirmed_by_type` record **which admin** approved a manual
  capture — for a manual gateway this is the audit substitute for a gateway
  signature, so it is mandatory, not optional.
- COD skips the proof step entirely: it goes `awaiting_confirmation` → `paid`
  on the single "collected" action.
- A rejected bank transfer never deletes the payment row; it returns to
  `awaiting_confirmation` so the attempt history survives.

## Zero-Total Settlement

An order whose `grand_total` is `0.00` — fully covered by a 100% coupon, gift
card, loyalty redemption, or store credit — has nothing for a gateway to
charge, and would otherwise sit at `payment_status = pending` forever.

`PaymentService::ensureZeroTotalSettlement()` creates a synthetic `0.00`
payment with `provider = system_credit` and `status = paid`, so the order
reconciles to `paid` through the **normal** path rather than through a special
case in the order state machine.

- The distinct `system_credit` label matters: reusing `cod` would make revenue
  and collection reports count phantom cash-on-delivery collections.
- If the order total later moves away from `0.00` (not possible today — order
  totals are immutable per `050`'s REQ-050-005 — but reachable once credit
  notes exist), the stale synthetic payment must be removed before normal
  reconciliation resumes.

## Webhook Processing Flow

Online gateways only.

```
POST /webhooks/payments/{provider}      (throttle:500,1)
  → Normalize payload via the driver    (pure; writes nothing)
  → If duplicate idempotency_key → return 200, skip
  → Resolve the Payment from the provider reference
      ├─ no match → quarantine event (tenant_id = NULL, processed = false)
      │             and return 200 so the provider stops retrying
      └─ match    → load THAT tenant's gateway credentials
  → verifyWebhookSignature(gateway, request, rawBody)   (400 if invalid)
  → Store raw event in payment_events (idempotency_key = "{provider}:{event_id}")
  → dispatch ProcessPaymentWebhookJob (queue: critical)
  → Return 200 immediately

ProcessPaymentWebhookJob:
  → Parse event_type
  → payment.succeeded → update intent/payment/order, fire OrderConfirmed
  → payment.failed    → update order, release inventory, fire OrderPaymentFailed
  → refund.succeeded  → update refund/order, fire RefundProcessed
```

## Webhook Security

- Signature verified using provider-specific HMAC (Paymob: HMAC-SHA512 over the
  provider's documented field ordering, compared with `hash_equals`)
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
payments.capture.confirm      # approve/reject a manual (COD / bank transfer) capture
payments.refund.initiate
payments.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/v1/payments                       (cross-tenant)
GET              /api/admin/v1/payments/{payment}

// Tenant admin surface
GET|POST         /api/tenant/v1/payment-gateways
GET|PUT|DELETE   /api/tenant/v1/payment-gateways/{gateway}
GET              /api/tenant/v1/payments                      tenantPermission:payments.show
GET              /api/tenant/v1/payments/{payment}            tenantPermission:payments.show
POST             /api/tenant/v1/payments/{payment}/approve    tenantPermission:payments.capture.confirm
POST             /api/tenant/v1/payments/{payment}/reject     tenantPermission:payments.capture.confirm  { reason }

// user surface — every route is scoped to the authenticated customer's own
// orders; a tenant-only filter would expose other shoppers' payments
GET              /api/user/v1/payment/methods                 (active gateways for current tenant)
POST             /api/user/v1/orders/{order}/pay              { payment_gateway }  (optional; omitted = tenant default)
GET              /api/user/v1/payments                        (own payments only)
GET              /api/user/v1/payments/{payment}              (own payments only)
POST             /api/user/v1/payments/{payment}/proof        (bank transfer only, multipart)

// Webhook surface (public, signature-verified)
POST             /api/webhooks/payments/paymob
```

Refund endpoints live in [refund.md](refund.md), not here.

## Payment Status Reference

| `payments.status` | Set by | Meaning |
|---|---|---|
| `pending` | online gateways | Intent created, gateway has not confirmed yet |
| `awaiting_confirmation` | manual gateways | Recorded, waiting on collection (COD) or proof (bank transfer) |
| `pending_approval` | manual gateways | Customer uploaded transfer proof, waiting on a Tenant Admin |
| `paid` | webhook (online) / admin action (manual) / system (zero-total) | Funds captured |
| `failed` | online gateways | Payment failed — no charge |
| `refunded` | `Modules/Refund` | `refunded_amount` covers the full `amount` |
| `partial_refund` | `Modules/Refund` | `refunded_amount` is greater than zero but below `amount` |

`refunded` / `partial_refund` are **derived**, never set by hand: they are
recomputed from the sum of that payment's non-failed refunds whenever a refund
row changes. See [refund.md](refund.md) § Refund Allocation.

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `RetryFailedPaymentWebhooksJob` | Every 5 minutes | Re-dispatch unprocessed `payment_events` |

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `PaymentSucceeded` | Online: webhook confirms. Manual: Tenant Admin approves capture. System: zero-total settlement created | Handled internally — triggers `OrderConfirmed` |
| `PaymentFailed` | Webhook reports failure | Handled internally — triggers `OrderPaymentFailed` |
| `ManualCaptureRejected` | Tenant Admin rejects an uploaded bank-transfer proof | Notify User (email) with the rejection reason |

Refund events (`RefundInitiated`, `RefundProcessed`, `RefundSettled`) are fired
by `Modules/Refund` — see [refund.md](refund.md).

## Database Tables

### `payment_gateways`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | enum(cod, bank_transfer, paymob, stripe, tap) | default `cod`; `system_credit` is system-only and never stored as a configurable gateway row |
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
| `provider_transaction_id` | varchar | nullable — manual gateways and zero-total settlements have no provider reference |
| `amount` | decimal(12,2) | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(pending, awaiting_confirmation, pending_approval, paid, failed, refunded, partial_refund) | default `pending` |
| `paid_at` | timestamp | nullable |
| `refunded_amount` | decimal(12,2) | default `0`; denormalized cache of non-failed refunds against this payment |
| `refunded_at` | timestamp | nullable; timestamp of the most recent refund allocation |
| `proof_path` | varchar | nullable; bank-transfer proof (private disk, never public URL) |
| `confirmed_by_id` | bigint unsigned | nullable (nullableMorphs); which admin approved a manual capture |
| `confirmed_by_type` | varchar | nullable (nullableMorphs) |
| `metadata` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(provider, provider_transaction_id)`. Manual and system captures leave
`provider_transaction_id` NULL and must not collide with each other — which the
plain composite unique already guarantees, because every engine this project
targets treats NULLs as distinct in a UNIQUE index. A partial index
(`CREATE UNIQUE INDEX … WHERE …`) is **not** used: that syntax is
PostgreSQL/SQLite-only and fails on MySQL. Indexes: `INDEX(tenant_id, order_id)`,
`INDEX(tenant_id, status)`.

`refunded_amount`/`refunded_at` are caches, not sources of truth — the ledger in
`refunds`/`refund_items` is authoritative, and these columns are recomputed from
it. They exist so "how much of this payment is still refundable" is a single
read rather than an aggregate on every refund attempt.

---

### `payment_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | **nullable**; FK → tenants, cascade. NULL marks a quarantined orphan — an event whose provider reference matched no payment, so no tenant could be resolved |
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

Money movement must be truthful, idempotent, and auditable — redirect callbacks are spoofable, and a marketplace adds split/settlement complexity. Outcome: gateway-abstracted payment intents whose state changes only via a **verified authority** for the gateway's kind — a signature-verified webhook for online gateways, an authenticated and recorded Tenant Admin action for manual ones — with idempotent processing and refund plumbing.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Initiate payment for own order; view own payment status | Own orders |
| Tenant Admin | `auth:tenant-api` | Configure gateway credentials (encrypted), view payments, initiate refunds | Own tenant |
| Vendor Admin | `auth:vendor-api` | View payment state of own sub-orders (read-only) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Webhook health, cross-tenant payment ops | All tenants |

### User stories (MVP)

- As a **buyer**, I want payment status to reflect gateway truth, so that a spoofed redirect can't mark my order paid.
  - Acceptance: redirect/return URLs only render UI; for online gateways, state transitions happen exclusively in the webhook handler after signature verification; unverifiable payloads → 400 + alert, never processed.
- As a **buyer paying by bank transfer**, I want to upload my transfer receipt and be told clearly when it's approved or rejected, so that I'm not left guessing whether my order is going through.
  - Acceptance: proof upload moves the payment to `pending_approval`; approval confirms the order; rejection returns the payment to `awaiting_confirmation` with a reason and lets me re-upload.
- As a **tenant admin**, I want COD orders to be markable as collected, so that cash sales close out in the same ledger as card sales.
  - Acceptance: the collect action records `confirmed_by`, sets the payment `paid`, and confirms the order through the same path an online capture takes.
- As a **buyer using a 100% coupon or gift card**, I want my free order to complete, so that a zero total isn't an unpayable order.
  - Acceptance: a `0.00` order is settled by a synthetic `system_credit` payment and reaches `payment_status = paid` without any gateway call.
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

Webhook out-of-order delivery (state machine tolerates late `authorized` after
`captured` as no-op); partial capture support per gateway; currency mismatch
between order and gateway account (block at initiation); orphan payments
(webhook for unknown order → quarantine queue, alert); a manual capture
approved by an admin for money that never actually arrived (mitigated by
recording `confirmed_by`, not preventable in software); a zero-total order that
never receives its synthetic settlement payment (would sit `pending` forever —
covered by `051`'s REQ-051-008 acceptance criteria).

### Resolved decisions

1. **First gateways** — `cod` + `bank_transfer` (one shared manual driver) plus
   **Paymob** as the real online driver that exercises the signature-verified
   webhook path end-to-end. Stripe and Tap are deferred; each is a new driver
   class with no contract change.
2. **Master merchant vs. per-tenant accounts** — per-tenant, already settled by
   the migrated schema (`payment_gateways.tenant_id` is a per-tenant row).
3. **COD as a pseudo-gateway in MVP** — yes. COD and bank transfer are the same
   *manual* gateway kind: no webhook, admin-confirmed capture, and refunds that
   can only be settled out-of-band. Treating COD as a real driver rather than a
   special case is what makes the manual refund path in
   [refund.md](refund.md) coherent instead of a dead end.

### Open decisions

1. Whether a rejected bank transfer should expire the order's inventory
   reservation immediately or allow a re-upload window first.
