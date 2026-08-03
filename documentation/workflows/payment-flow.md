# Payment Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Payment Architecture

```mermaid
flowchart TD
  A[Order created status=pending] --> ZT{grand_total = 0.00?}
  ZT -->|yes| ZS[Synthetic system_credit payment, status=paid] --> V
  ZT -->|no| B[POST /api/user/v1/orders/{order}/pay]
  B --> C[PaymentService::createIntent]
  C --> D[PaymentGatewayFactory::driver provider]
  D --> CAP{Gateway kind}

  CAP -->|online: paymob| E[Gateway::createIntent]
  E --> F[Store payment_intent + payment status=pending]
  F --> G[Return hosted payment URL to frontend]
  G --> J[Buyer pays; redirect back renders UI only]
  J --> L[Provider sends webhook]
  L --> M[POST /api/webhooks/payments/paymob]
  M --> N[VerifyWebhookSignature middleware]
  N -->|invalid signature| ERR[403 — reject, no write]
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

  CAP -->|manual: cod| MC[payment status=awaiting_confirmation]
  CAP -->|manual: bank_transfer| MB[payment status=awaiting_confirmation]
  MB --> MP[Buyer uploads proof → pending_approval]
  MC --> MA{Tenant admin decision}
  MP --> MA
  MA -->|approve| MV[payment=paid, confirmed_by recorded] --> V
  MA -->|reject| MR[back to awaiting_confirmation, buyer may re-upload]
```

Two trust boundaries, one per gateway kind: a **verified signature** for online
gateways, an **authenticated and recorded admin action** for manual ones. A
redirect back from a hosted page is never either of them.

## Gateway Abstraction

Every payment provider implements `PaymentGatewayInterface`:

```php
interface PaymentGatewayInterface
{
    public function capabilities(): GatewayCapabilities; // kind, supportsWebhook, supportsPartialRefund, requiresProof
    public function createIntent(PaymentIntentDTO $dto): PaymentIntentResult;
    public function confirmPayment(string $providerIntentId): PaymentResult;
    public function refund(string $providerTransactionId, int $amountCents, string $idempotencyKey): RefundResult;
    public function handleWebhook(Request $request): WebhookEvent;
    public function verifyWebhookSignature(Request $request): bool;
}
```

`capabilities()` is what the service branches on — never a hard-coded provider
name. A driver is either **online** (has a webhook, refunds via API) or
**manual** (no webhook, capture and refund both confirmed by an admin).

| Driver | Kind | Status |
|---|---|---|
| `CodGateway` | manual | MVP — cash collected on delivery |
| `BankTransferGateway` | manual | MVP — buyer uploads proof, admin approves |
| `PaymobGateway` | online | MVP — Paymob (Egypt/MENA), HMAC-verified webhook, partial refunds |
| `StripeGateway` | online | Deferred |
| `TapGateway` | online | Deferred |

Gateway selected via `PaymentGatewayFactory::driver($tenant->paymentGateway->provider)`.
Adding a deferred driver later is a new class only — no change to
`PaymentService`, the contract, or the schema.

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

## Online Capture (Paymob)

```
POST /api/user/v1/orders/{order}/pay  { payment_gateway: "paymob" }
  → PaymentService::createIntent()
  → payment_intents row, payment row status=pending
  → return redirect URL — order stays pending, nothing is trusted yet
  ↓
Buyer pays at Paymob; buyer is redirected back (UI only, no state change)
  ↓
POST /api/webhooks/payments/paymob     ← the only thing that changes state
  → verifyWebhookSignature()  (HMAC-SHA512 over Paymob's documented field
    ordering, compared with hash_equals) — 403 and no write if it fails
  → store raw event, dedupe on idempotency_key
  → ProcessPaymentWebhookJob:
      payment.succeeded → payment.status = paid, paid_at set
                          order.payment_status = paid, order → confirmed
      payment.failed    → order.payment_status = failed, inventory released
```

## Manual Capture (COD and Bank Transfer)

There is no webhook and no provider API. The trust boundary is an
authenticated, recorded Tenant Admin action instead of a signature.

```
POST /api/user/v1/orders/{order}/pay  { payment_gateway: "cod" | "bank_transfer" }
  → payment row status = awaiting_confirmation   (no redirect URL)
  ↓
  ── bank_transfer only ──────────────────────────────
  POST /api/user/v1/payments/{payment}/proof  (multipart)
    → proof_path stored on a private disk
    → payment.status = pending_approval
  ────────────────────────────────────────────────────
  ↓
POST /api/tenant/v1/payments/{payment}/approve      POST .../reject { reason }
  → payment.status = paid                            → payment.status =
    paid_at set, confirmed_by recorded                  awaiting_confirmation
    order.payment_status = paid, order → confirmed      proof cleared,
    Fire PaymentSucceeded                                buyer may re-upload
                                                        Fire ManualCaptureRejected
```

COD skips the proof step entirely — `awaiting_confirmation → paid` on the single
"cash collected" action. `confirmed_by` is mandatory in both cases: for a manual
gateway it is the audit substitute for a gateway signature.

## Zero-Total Settlement

An order fully covered by a coupon, gift card, loyalty redemption, or store
credit has `grand_total = 0.00` — no gateway can charge it, and without this it
would sit `pending` forever.

```
PaymentService::ensureZeroTotalSettlement($order)
  → synthetic payment: amount 0.00, provider = system_credit, status = paid
  → order.payment_status = paid through the normal reconciliation path
```

`system_credit` is a distinct, non-selectable label — reusing `cod` would make
revenue reports count cash collections that never happened.

## Refund Workflow

Full allocation rules live in [modules/refund.md](../modules/refund.md)
§ Refund Allocation; this is the shape only.

```
POST /api/tenant/v1/orders/{order}/refunds/preview  { items[] }
  → canonical refundable math, no mutation — what every surface displays
  ↓
POST /api/tenant/v1/orders/{order}/refunds  { items[], reason, method }
  → validate against remaining headroom
    (payment.amount − refunds in pending | manual_pending | succeeded)
  → lock the order's paid payments FOR UPDATE, allocate oldest-first
  → one refunds header per payment leg, refund_items split pro-rata
    with separate amount (net) and tax_amount
  ↓
  ├─ online leg  → Gateway::refund(txn, cents, idempotencyKey)
  │                 status stays pending until refund.succeeded webhook
  │                 → succeeded / failed
  │
  └─ manual leg  → status = manual_pending immediately (amount reserved)
                    money moves out-of-band
                    POST /api/tenant/v1/refunds/{refund}/settle
                    → succeeded, settled_at + settled_by recorded
  ↓
  payments.refunded_amount/at, order_items.refunded_amount/qty,
  orders.refunded_total, derived payment_status all updated
  Fire RefundProcessed → email to User
```

A single split-tender order can produce one online leg and one manual leg from
the same refund request; each is dispatched by its own payment's gateway.

**Dispatch and cascade are deliberately not one transaction.** Money already
moved externally cannot be rolled back by `DB::rollBack()`; a cascade failure
after a successful dispatch raises a `Log::critical` reconciliation incident.

## Failed Webhook Recovery

The `RetryFailedPaymentWebhooksJob` runs every 5 minutes:
- Queries `payment_events WHERE processed = false AND created_at < NOW() - 5min`
- Re-dispatches `ProcessPaymentWebhookJob` for each
- After 3 failures: flag for manual review, alert platform admin

A `manual_pending` refund is **not** a stuck refund — it is waiting on a human
by design, and belongs in an ops work queue, not this recovery job.

## Payment Status Reference

`payments.status` and `orders.payment_status` share the same vocabulary.
Authoritative list: [modules/payment.md](../modules/payment.md)
§ Payment Status Reference.

| Status | Meaning |
|---|---|
| `pending` | Online intent created; gateway has not confirmed |
| `awaiting_confirmation` | Manual gateway recorded; awaiting COD collection or transfer proof |
| `pending_approval` | Transfer proof uploaded; awaiting tenant admin |
| `paid` | Funds captured (webhook, admin action, or zero-total settlement) |
| `failed` | Payment failed — no charge |
| `refunded` | Refunded amount covers the full captured amount |
| `partial_refund` | Refunded amount is above zero but below the captured amount |

`refunded` / `partial_refund` are derived from the refund ledger, never set
directly.
