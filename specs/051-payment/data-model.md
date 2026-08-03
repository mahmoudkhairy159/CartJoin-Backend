# Data Model: Payment Module Implementation

> **Amended 2026-08-03.** The original version of this file said "No new
> migrations." That is no longer true — REQ-051-006 (manual capture),
> REQ-051-007 (Paymob) and REQ-051-008 (zero-total settlement) each need
> columns the scaffold doesn't have. Four migrations are listed below.

## New Migrations

| # | Table | Change | Driven by |
|---|---|---|---|
| 1 | `payments` | Add `refunded_amount` decimal(12,2) default `0`, `refunded_at` timestamp nullable | Refund cache; consumed by `052`, required by planned `Invoice` |
| 2 | `payments` | Add `proof_path` varchar nullable, `confirmed_by_id` bigint unsigned nullable + `confirmed_by_type` varchar nullable (`nullableMorphs('confirmed_by')`) | REQ-051-006 |
| 3 | `payments` | Extend `status` enum with `awaiting_confirmation`, `pending_approval`; make `provider_transaction_id` **nullable** and rebuild the `(provider, provider_transaction_id)` unique to tolerate nulls | REQ-051-006, REQ-051-008 |
| 4 | `orders` | Add `paid_at` timestamp nullable; extend `payment_status` enum with `awaiting_confirmation`, `pending_approval` | REQ-051-006 |

Migration 4 targets a table owned by `Modules/Order`, but lives in
`Modules/Payment/Database/migrations/` — Payment is what writes those columns,
and `050-order` is already implemented and merged, so its own migrations are not
reopened. See `specs/050-order/spec.md` § Amendments.

Migration 3's nullable change matters more than it looks: manual captures and
zero-total settlements have no provider reference, so with a `NOT NULL` column
and a plain composite unique, the second COD order on a tenant would collide
with the first.

## Entities (existing schema, enum casts added)

### PaymentGateway (`payment_gateways` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | — |
| `provider` | enum → **new `PaymentGatewayProvider` backed enum cast** | `cod`, `bank_transfer`, `paymob` (implemented); `stripe`, `tap` (deferred). `system_credit` is a `PaymentGatewayProvider` case but is **never** a `payment_gateways` row — it is system-only and excluded from `selectableValues()` |
| `config` | json, encrypted | Never exposed in any Resource (REQ-051-001) |

### PaymentIntent (`payment_intents` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `PaymentIntentStatus` backed enum cast** | pending/requires_action/processing/succeeded/failed/cancelled |
| `provider_intent_id` | nullable varchar | Used to resolve tenant on webhook ingestion (never trusted from payload directly) |

Manual gateways create no `PaymentIntent` — there is no gateway-side attempt to
represent.

### Payment (`payments` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `PaymentStatus` backed enum cast** | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund` |
| `provider_transaction_id` | nullable varchar | Null for manual + system captures; unique per `(provider, provider_transaction_id)`, null-tolerant |
| `refunded_amount` | decimal(12,2), default 0 | Denormalized cache of non-failed refunds; authoritative ledger stays in `refunds`/`refund_items` |
| `refunded_at` | nullable timestamp | Most recent refund allocation |
| `proof_path` | nullable varchar | Bank-transfer proof; **private disk**, never a public URL in any Resource |
| `confirmed_by` | `nullableMorphs` | Which admin approved a manual capture — mandatory whenever a manual gateway's payment reaches `paid` |

### PaymentEvent (`payment_events` table)

| Field | Type | Notes |
|---|---|---|
| `idempotency_key` | varchar, unique | Computed as `"{provider}:{provider_event_id}"` at ingestion (per research.md) |
| `processed` | boolean | `false` for orphan/quarantined events until resolved |

## New Backed Enums

- **`PaymentIntentStatus`**, **`PaymentStatus`**, **`PaymentGatewayProvider`**, **`GatewayKind`** (`online`, `manual`) — all with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).
- `PaymentStatus`'s value set must stay identical to `Modules/Order`'s own `PaymentStatus` enum and to `documentation/modules/payment.md` § Payment Status Reference.

## New Contracts (no schema)

- **`PaymentServiceInterface`**: `createIntent()`, `handleWebhook()`, `getActiveMethods()`, `uploadProof()`, `approveManualCapture()`, `rejectManualCapture()`, `ensureZeroTotalSettlement()`.
- **`PaymentGatewayInterface`**: `capabilities()`, `createIntent()`, `confirmPayment()`, `refund()`, `handleWebhook()`, `verifyWebhookSignature()`.
- **`GatewayCapabilities`** (readonly DTO, not persisted): `kind` (`GatewayKind`), `supportsWebhook`, `supportsPartialRefund`, `requiresProof`. This is what `PaymentService` and `052-refund` branch on — never a provider-name string comparison.
- **`PaymentInitiatorInterface`** (owned by `Order`, 050): `initiate(Order $order): PaymentInitiationResult` — implemented by `PaymentService` in this spec.

## State / Lifecycle

`PaymentIntent.status`: `pending → {requires_action, processing} → {succeeded, failed, cancelled}` (online only).

`Payment.status`, by gateway kind:

```
online:  pending ──────────────────────────▶ paid | failed      (webhook only)
manual:  awaiting_confirmation ──▶ pending_approval ──▶ paid     (bank transfer)
         awaiting_confirmation ─────────────────────▶ paid       (COD)
         pending_approval ──(reject)──▶ awaiting_confirmation
system:  (created directly) ─────────────────────────▶ paid      (zero-total)

any paid ──(driven by 052-refund)──▶ partial_refund | refunded
```

Online transitions happen exclusively via `ProcessPaymentWebhookJob`, never a
redirect handler. Manual transitions happen exclusively via the authenticated
tenant-admin approve/reject endpoints, and always write `confirmed_by`.
`refunded` / `partial_refund` are **derived** from the refund ledger by `052`,
never assigned directly.
