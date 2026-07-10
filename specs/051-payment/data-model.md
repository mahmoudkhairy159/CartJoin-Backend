# Data Model: Payment Module Implementation

No new migrations. Existing schema (already matches the doc exactly) is
sufficient.

## Entities (existing schema, enum casts added)

### PaymentGateway (`payment_gateways` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | — |
| `provider` | enum → **new `PaymentGatewayProvider` backed enum cast** | stripe/paypal/tap/paymob/cod/bank_transfer |
| `config` | json, encrypted | Never exposed in any Resource (REQ-051-001) |

### PaymentIntent (`payment_intents` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `PaymentIntentStatus` backed enum cast** | pending/requires_action/processing/succeeded/failed/cancelled |
| `provider_intent_id` | nullable varchar | Used to resolve tenant on webhook ingestion (never trusted from payload directly) |

### Payment (`payments` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `PaymentStatus` backed enum cast** | pending/paid/failed/refunded/partial_refund |
| `provider_transaction_id` | varchar | Unique per `(provider, provider_transaction_id)` |

### PaymentEvent (`payment_events` table)

| Field | Type | Notes |
|---|---|---|
| `idempotency_key` | varchar, unique | Computed as `"{provider}:{provider_event_id}"` at ingestion (per research.md) |
| `processed` | boolean | `false` for orphan/quarantined events until resolved |

## New Backed Enums

- **`PaymentIntentStatus`**, **`PaymentStatus`**, **`PaymentGatewayProvider`** — all with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).

## New Contracts (no schema)

- **`PaymentServiceInterface`**: `createIntent()`, `handleWebhook()`, `getActiveMethods()`.
- **`PaymentGatewayInterface`**: `createIntent()`, `confirmPayment()`, `refund()`, `handleWebhook()`, `verifyWebhookSignature()`.
- **`PaymentInitiatorInterface`** (owned by `Order`, 050): `initiate(Order $order): PaymentInitiationResult` — implemented by `PaymentService` in this spec.

## State / Lifecycle

`PaymentIntent.status`: `pending → {requires_action, processing} → {succeeded, failed, cancelled}`.
`Payment.status`: `pending → {paid, failed} → {refunded, partial_refund}` (the refund transitions themselves are driven by `052-refund`, out of this spec's scope). Both state changes happen exclusively via `ProcessPaymentWebhookJob`, never a redirect handler.
