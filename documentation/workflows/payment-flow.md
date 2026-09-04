# Payment Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Payment Architecture

Since spec `079-multi-vendor-checkout`, a checkout-originated payment charges the
**umbrella invoice** once (`payments.invoice_id`, `order_id` NULL) and every state
change mirrors `payment_status` onto **all** child orders. `orders.status` moves only
through the `PaymentSucceeded`/`PaymentFailed` listeners calling
`confirmOrder()`/`failOrder()` per order.

```mermaid
flowchart TD
  A[Invoice issued at checkout — orders pending] --> ZT{external_payment_due = 0.00?}
  ZT -->|yes| ZS[initiateZeroTotalForInvoice — synthetic system_credit payment, status=paid] --> V
  ZT -->|no| B[POST /api/user/v1/orders/{order}/pay — resolves the order's invoice]
  B --> C[PaymentService::initiate — invoice-level lock, re-charge guards]
  C --> D[Resolve driver via payment-gateway.{provider} binding]
  D --> CAP{Gateway kind}

  CAP -->|online: paymob| E[Gateway::createIntent]
  E --> F[Store payment_intent + payment status=pending — invoice_id set]
  F --> G[Return redirect_url to frontend]
  G --> J[Buyer pays; redirect back renders UI only]
  J --> L[Provider sends webhook]
  L --> M[POST /api/webhooks/payments/paymob]
  M --> N[Match payment → verify signature against THAT tenant's secret]
  N -->|invalid signature| ERR[400 — reject, no write]
  N -->|no matching payment| QUAR[Quarantine orphan event — tenant_id NULL, 200]
  N -->|valid| O[Store raw event in payment_events]
  O --> P{Duplicate tenant-scoped idempotency_key?}
  P -->|yes| Q[Return 200 — skip processing]
  P -->|no| R[Dispatch ProcessPaymentWebhookJob — critical queue]
  R --> S[Return 200 immediately]
  S --> T[Job locks event row + payment row, then transitions]
  T --> U{normalized status}
  U -->|succeeded| V[payment=paid → mirror all child orders + invoice paid]
  U -->|failed / cancelled| W[payment=failed → failOrder per child order]
  U -->|refunded| X[Route to RefundService pending-refund markers]

  CAP -->|manual: cod| MC[payment status=awaiting_confirmation]
  CAP -->|manual: bank_transfer| MB[payment status=awaiting_confirmation]
  MB --> MP[Buyer uploads proof → pending_approval]
  MC --> MA{Tenant admin decision}
  MP --> MA
  MA -->|approve| MV[payment=paid, confirmed_by recorded, all orders paid] --> V
  MA -->|reject| MR[back to awaiting_confirmation, buyer notified, may re-upload]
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
    public function supportedCurrencies(): array;        // [] = any; Paymob = ['EGP']
    public function createIntent(PaymentGateway $gateway, array $payload): array;
    public function confirmPayment(PaymentGateway $gateway, string $providerIntentId): void;
    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult;
    public function handleWebhook(array $payload): array;
    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool;
}
```

`capabilities()` is what the service branches on — never a hard-coded provider
name. A driver is either **online** (has a webhook, refunds via API) or
**manual** (no webhook, capture and refund both confirmed by an admin). Drivers
are resolved through the container's named bindings (`payment-gateway.cod`,
`payment-gateway.bank_transfer`, `payment-gateway.paymob`,
`payment-gateway.system_credit`).

| Driver | Kind | Status |
|---|---|---|
| `CodGateway` | manual | MVP — cash collected on delivery |
| `BankTransferGateway` | manual | MVP — buyer uploads proof, admin approves |
| `PaymobGateway` | online | MVP — Paymob (Egypt/MENA), HMAC-verified webhook, partial refunds, EGP only |
| `StripeGateway` / `TapGateway` | online | Deferred — no driver, no named binding, no DB enum value |

Adding a deferred driver later is a new class plus a named binding (and a
`payment_gateways.provider` enum value) — no change to `PaymentService` or the
contract.

## Credential Security

Gateway credentials stored in `payment_gateways.config` are **encrypted** with
`Crypt::encryptString()` (model mutator) and decrypted only inside drivers via
`decryptConfig()`. The column is `$hidden`, and resources expose only a boolean
`has_config` — raw keys never appear in any API response.

## Webhook Security

1. Signature verified against the **owning tenant's** secret before any state change — 400 if invalid
2. Unmatched references are quarantined (`tenant_id = NULL`, `orphan:`-prefixed key, accepted 200, never verified — there is no secret to check)
3. Raw event stored in `payment_events` before async processing
4. `idempotency_key = "{tenant_id}:{provider}:{provider_event_id}"` — UNIQUE constraint prevents double-processing
5. Webhook endpoint is unauthenticated but rate-limited (`throttle:500,1`)
6. Webhook endpoint returns 200 immediately after storing the event and dispatching the job

## Online Capture (Paymob)

```
POST /api/user/v1/orders/{order}/pay  { payment_gateway: "paymob" }
  → PaymentService::initiate(invoice)     — locks payment:initiate:invoice:{id}
  → payment_intents row, payment row status=pending (invoice_id set, order_id NULL)
  → return redirect_url — invoice + orders stay pending, nothing is trusted yet
  ↓
Buyer pays at Paymob; buyer is redirected back (UI only, no state change)
  ↓
POST /api/webhooks/payments/paymob     ← the only thing that changes state
  → verifyWebhookSignature()  (HMAC-SHA512 over Paymob's documented field
    concatenation, compared with hash_equals) — 400 and no write if it fails
  → store raw event, dedupe on the tenant-scoped idempotency_key
  → ProcessPaymentWebhookJob:
      succeeded → payment.status = paid, paid_at set
                  EVERY child order: payment_status = paid, paid_at set
                  PaymentSucceeded → confirmOrder per order + invoice → paid
      failed    → payment.status = failed → PaymentFailed → failOrder per order
      refunded  → routed to RefundService's pending-refund markers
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
    all child orders: payment_status = paid             proof cleared,
    Fire PaymentSucceeded (afterCommit)                 buyer notified (database
                                                        channel, invoice reference),
                                                        Fire ManualCaptureRejected
```

COD skips the proof step entirely — `awaiting_confirmation → paid` on the single
"cash collected" action; bank transfer requires `pending_approval` **and** a stored
proof before approval. `confirmed_by` is mandatory in both cases: for a manual
gateway it is the audit substitute for a gateway signature.

## Zero-Total Settlement

An invoice fully covered by checkout tenders — coupon, gift card, loyalty,
store credit — has `external_payment_due = 0.00`; no gateway can charge it, and
without this path it would sit `pending` forever.

```
PaymentService::initiateZeroTotalForInvoice($invoice)
  → synthetic payment: amount 0.00, provider = system_credit, status = paid (invoice_id set)
  → every child order: payment_status = paid through the normal reconciliation path
  → PaymentSucceeded fired (ConfirmOrderOnPaymentSucceeded + Invoice's mark-paid listener)
```

`system_credit` is a distinct, non-selectable label — reusing `cod` would make
revenue reports count cash collections that never happened.

## Refund Workflow

Full allocation rules live in [modules/refund.md](../modules/refund.md)
§ Refund Allocation; this is the shape only.

```
POST /api/tenant/v1/orders/{order}/refunds/preview  { lines[], amount }
  → canonical refundable math, no mutation — what every surface displays
  ↓
POST /api/tenant/v1/orders/{order}/refunds  { lines[], amount, method, idempotency_key? }
  → validate against the per-order ceiling AND remaining payment headroom
    (payment.amount − refunds in pending | manual_pending | succeeded, across siblings)
  → lock the order's paid payments (order-linked + invoice-level) FOR UPDATE,
    allocate oldest-first
  → one refunds header per payment leg under one RefundCommand,
    refund_items split pro-rata with separate amount (net) and tax_amount
  ↓
  ├─ online leg  → Gateway::refund(txn, cents, idempotencyKey)
  │                 status stays pending until the refund webhook confirms
  │                 → succeeded / failed
  │
  └─ manual leg  → status = manual_pending immediately (amount reserved)
                    money moves out-of-band
                    POST /api/tenant/v1/refunds/{refund}/settle
                    → succeeded, settled_at + settled_by recorded
  ↓
  payments.refunded_amount/at (across all sibling orders), order_items.refunded_amount/qty,
  orders.refunded_total, derived payment_status all updated by RefundService::syncCaches
  Fire RefundSucceeded → Invoice credit note + Wallet credit + Loyalty compensation + webhook
```

A shared invoice payment can produce one refund leg per sibling order from
separate requests; each leg is dispatched by its own payment's gateway and
reserved against both the payment headroom and the order's own ceiling.

**Dispatch and cascade are deliberately not one transaction.** Money already
moved externally cannot be rolled back by `DB::rollBack()`; a cascade failure
after a successful dispatch raises a `Log::critical` reconciliation incident.

## Failed Webhook Recovery

The `RetryFailedPaymentWebhooksJob` (scheduled every 5 minutes via
`bootstrap/app.php`, `maintenance` queue, tenant-parameterized):
- Queries `payment_events WHERE processed = false AND tenant_id IS NOT NULL AND created_at < NOW() - 10min` (batch 200)
- Re-derives the normalized payload and re-resolves the payment (including intent-referenced events)
- Re-dispatches `ProcessPaymentWebhookJob` (which itself retries 3× on the `critical` queue)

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

`refunded` / `partial_refund` are derived from the refund ledger (per shared
payment, across all sibling orders) by `RefundService::syncCaches()` — never set
directly, except by an online gateway's own `refunded` webhook.
