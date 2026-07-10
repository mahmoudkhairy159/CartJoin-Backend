# Payment Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 051
> **Module**: `Modules/Payment/`

## Overview

Payment manages per-tenant gateway configuration, payment intent creation,
transaction records, and webhook-driven state transitions — order
confirmation happens exclusively through signature-verified provider
webhooks, never through redirect callbacks a client could spoof. This spec
implements Payment as the second module in this tier, consuming `Order`
(050)'s new `PaymentInitiatorInterface` port.

## Problem / Current State

`Modules/Payment/` is scaffold-only: migrations for `payment_gateways`,
`payment_intents`, `payments`, `payment_events` exist (matching the doc,
except see the Refund note below) and match the doc's schema exactly;
Eloquent models exist with correct relations; one stub `User/PaymentController.php`;
empty Admin/Tenant/Vendor route files. No Contracts, Services, Repositories,
ACL, Requests, Resources, or tests exist.

**Scope correction versus the doc**: `documentation/modules/payment.md`
describes a `Refund` model/table/`RefundServiceInterface` as part of
*this* module — but `Modules/Payment`'s actual migrations contain **no**
`refunds` table, and a fully separate `Modules/Refund/` already exists in
this codebase with its own richer schema (`refunds`, `refund_items`,
`refund_events`, `refund_status_history`) — consistent with
`specs/SPEC-KIT-BACKLOG.md`'s own tier ordering, which specs `Refund` as
module `052`, sequenced immediately after this one. This spec therefore
scopes Payment strictly to gateway configuration, intent creation,
transaction records, and webhook processing — refund *initiation* and its
own workflow belong to `052-refund`, which will consume this module's
`PaymentServiceInterface` to look up the underlying transaction to refund
against.

## Outcome

`Modules/Payment` gains a full Controller→Service→Repository→Contract stack
across Admin (cross-tenant read-only)/Tenant (gateway config + transaction
view)/User (payment initiation + own status) surfaces; a
`PaymentGatewayInterface` contract with a working `CodGateway` driver (per
Clarifications, MVP scope); signature-verified, idempotent webhook
processing queued through `ProcessPaymentWebhookJob`; and binds to `Order`
(050)'s `PaymentInitiatorInterface` so checkout's step 7 actually works
end-to-end.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Initiate payment for own order, view own payment status | Own orders |
| Tenant Admin | `tenant-api` | Configure gateway credentials (encrypted), view transactions | Own tenant |
| Vendor Admin | `vendor-api` | Read-only view of payment state for own order items | Own vendor + current tenant |
| Platform Admin | `admin-api` | Cross-tenant payment oversight, webhook health | All tenants |
| Public (webhook) | signature-verified, no guard | Deliver provider payment events | Trust boundary is the signature, not a JWT |

## User Stories

- As a **Customer**, I want my order to be marked paid only when the gateway actually confirms it, so that a spoofed redirect can never fake a successful payment.
- As the **system**, I want a replayed or duplicate webhook event to be a safe no-op, so that provider retries never double-process a payment.
- As a **Tenant Admin**, I want my gateway credentials stored encrypted and never echoed back, so that a database leak doesn't leak my payment provider's API keys.
- As a **maintainer**, I want Payment to bind to `Order`'s existing `PaymentInitiatorInterface` port, so that checkout (050) works end-to-end without either module needing to change its own contract.

## Functional Requirements

### Gateway Configuration

**REQ-051-001**: A Tenant Admin can create, update, activate/deactivate, and
delete a payment gateway configuration for their own tenant, with
credentials stored as encrypted JSON and never exposed in any API response.
- Acceptance: `GET`/list responses never include decrypted credential
  values; only `is_active`/`label`/`provider`/`sort_order` are visible.

### Payment Intent Creation and `PaymentInitiatorInterface` Binding

**REQ-051-002**: `PaymentService` implements `Order`'s (050)
`PaymentInitiatorInterface::initiate(Order $order): PaymentInitiationResult`,
creating a `PaymentIntent` via the tenant's active gateway and returning a
result Order's checkout step 7 can act on (redirect URL for hosted gateways,
or immediate success for COD).
- Acceptance: Checkout (050) calls this interface and receives a concrete
  result without any code change to Order itself — the binding is
  registered entirely in `PaymentServiceProvider`.

### Webhook-Driven State Transitions

**REQ-051-003**: Payment state (`payments.status`, and by extension the
order's `payment_status`) changes exclusively through signature-verified
webhook processing — never through a redirect/return URL handler, which may
only render UI.
- Acceptance: An unverifiable webhook payload (bad/missing signature)
  returns 400/403 and writes no state change; a valid `payment.succeeded`
  event fires `OrderConfirmed` (consumed by Order's own event listeners);
  a valid `payment.failed` event fires `OrderPaymentFailed` and releases the
  order's inventory reservation (via `InventoryServiceInterface::releaseReservation()`).

### Idempotent Webhook Processing

**REQ-051-004**: A replayed or duplicate webhook event (same
`(provider, provider_event_id)`) is processed at most once; a replay
returns 200 as a safe no-op.
- Acceptance: `payment_events.idempotency_key` (derived from
  `provider`+`provider_event_id`) has a `UNIQUE` constraint; the ingestion
  path checks for an existing row before dispatching
  `ProcessPaymentWebhookJob`, matching `ShippingProvider`'s (048) own
  already-correct dedupe pattern.

### Currency Validation at Initiation

**REQ-051-005**: Initiating payment is blocked (not silently proceeded)
when the order's currency doesn't match what the tenant's active gateway
account supports.
- Acceptance: A currency mismatch at `createIntent()` time returns a clear
  error before any provider API call is made, not a runtime failure deep
  inside the gateway driver.

## Compliance Gaps

> IMPLEMENT spec — no code exists yet; this section lists doc-vs-architecture inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc describes `Refund` as part of this module, but the actual codebase already has a fully separate `Modules/Refund/` with its own richer schema, matching the backlog's own tier ordering | `documentation/modules/payment.md` vs. actual `Modules/Refund/` migrations and `specs/SPEC-KIT-BACKLOG.md` | Resolved — scope corrected in this spec |
| No `PaymentIntentStatus`/`PaymentStatus`/`PaymentGatewayProvider` backed enums exist despite the doc defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- A checkout's payment step (050's `PaymentInitiatorInterface::initiate()`) resolves to a real `PaymentService` implementation and returns a usable result.
- No payment or order ever transitions to a paid/failed state except via a signature-verified webhook.
- A replayed webhook event never double-processes a payment or double-fires `OrderConfirmed`.
- Gateway credentials are never observable via any API response, in any guard.

## Tenant Isolation Rules

- `payment_gateways`, `payment_intents`, `payments`, and `payment_events` are
  all scoped to a single tenant via their own `tenant_id` column;
  `tenant_id` for the Tenant/User surfaces is always resolved from context,
  never the request body.
- The public webhook surface has no guard — its trust boundary is the
  provider signature, exactly as established and already correct in
  `048-shipping-provider-audit`'s `ShippingWebhookService`. The `tenant_id`
  a webhook event applies to is derived from the `PaymentIntent`/`Order`
  the event's `provider_intent_id`/`provider_transaction_id` resolves to —
  never trusted directly from the webhook payload body, since providers
  don't inherently know about this platform's tenants.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `PaymentGateway` | Per-tenant gateway configuration, encrypted credentials | Yes |
| `PaymentIntent` | A gateway-side payment attempt tied to one order | Yes |
| `Payment` | A confirmed (or failed) transaction record | Yes |
| `PaymentEvent` | Raw webhook event log, append-only, idempotency-keyed | Yes |

## Reference Modules

- `ShippingProvider` (`048-shipping-provider-audit`) — the already-correct signed-webhook trust boundary, dedupe-by-idempotency-key pattern this spec's webhook ingestion reuses directly.
- `Cart` (`045-cart-audit`) / `Order` (`050-order`) — the consumer-owned-port pattern (`PaymentInitiatorInterface`) this spec's `PaymentService` binds to.
- `Inventory` (`049-inventory-audit`) — `releaseReservation()`, called on `payment.failed`.

## Documentation Sources

- `documentation/modules/payment.md`
- `documentation/workflows/payment-flow.md`
- `.specify/memory/constitution.md`
- `specs/050-order/spec.md` (defines `PaymentInitiatorInterface`, the contract this spec binds to)
- `specs/048-shipping-provider-audit/spec.md` (the signed-webhook pattern reused here)

## Edge Cases

- A webhook arrives for a `provider_intent_id` that doesn't match any known `PaymentIntent` (orphan event) — per the doc's own risk note, this is quarantined (stored, marked unprocessable, alerted) rather than silently dropped or erroring the whole webhook endpoint.
- A `payment.succeeded` webhook arrives after a `payment.failed` webhook for the same intent (out-of-order delivery) — the state machine tolerates this as a no-op on the already-terminal state, per the doc's own risk note, rather than flipping the order back to paid.
- Currency mismatch between the order and the gateway account — blocked at initiation (REQ-051-005), not discovered later.

## Assumptions

- Per Clarifications, `CodGateway` is the only real driver implemented in this MVP; `PaymentGatewayInterface` is fully defined so Stripe/Tap/Paymob drivers can be added later without changing the contract or `PaymentService`.
- The doc's Open Decision #2 ("platform master merchant vs. per-tenant gateway accounts") is already effectively answered by the existing schema — `payment_gateways.tenant_id` is a per-tenant row — so this spec builds per-tenant gateway accounts, consistent with what's already migrated.
- Refund initiation, refund webhooks, and the `refunds` table entirely belong to `052-refund` — this spec exposes only what `052-refund` needs to consume (a way to look up the underlying `Payment`/transaction reference for a given order).

## Dependencies

- **Requires**: `Order` (050, this same tier — supplies `PaymentInitiatorInterface`), `Inventory` (049, already audited — supplies `releaseReservation()` for the failure path).
- **Enables**: `Refund` (052), `OrderReturn` (053) — both explicitly sequenced after this spec in the tier.

## Out of Scope

- Real gateway drivers beyond `CodGateway` (Stripe, Tap, Paymob) — Phase 2 per Clarifications and the doc's own open decision #1.
- Refund initiation/workflow — entirely `052-refund`'s scope, per this spec's Compliance Gaps correction.
- Settlement/payout allocation for multi-vendor split orders — the doc's own Marketplace scenario explicitly defers this to `SettlementPayout` (058, Tier 8), not this spec.

## Clarifications

### Session 2026-07-10

- Q: Which gateway(s) should this MVP actually implement — a real hosted gateway (Stripe/Tap/Paymob) or COD as a pseudo-gateway? → A: COD only for this MVP — `PaymentGatewayInterface` fully defined so Stripe/Tap/Paymob can be added later without contract changes
