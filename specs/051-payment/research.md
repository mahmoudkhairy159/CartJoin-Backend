# Research: Payment Module Implementation

No `NEEDS CLARIFICATION` markers remain — the one open decision (gateway
scope) was resolved in `/speckit.clarify`. This file documents the remaining
implementation-pattern decisions.

## Decision: `CodGateway` as the sole MVP driver

**Decision**: `CodGateway implements PaymentGatewayInterface` — `createIntent()`
immediately returns a `succeeded`-equivalent result with no external call
(COD has no capture step; the "payment" is settled physically on delivery),
`confirmPayment()`/`refund()` are no-ops returning success,
`verifyWebhookSignature()` always returns `true` (COD has no webhook
source — no external provider sends events for it), `handleWebhook()` is
unreachable in practice since COD never receives webhooks.

**Rationale**: Per Clarifications, COD is the only real driver for this MVP.
Implementing it fully (not stubbing it out) lets every other requirement
(REQ-051-002 through 005) be exercised end-to-end in tests without external
sandbox credentials.

**Alternatives considered**: A `NullGateway`/stub that always fails —
rejected: COD is the doc's own explicitly-named MVP option and is a real,
usable payment method for a marketplace, not a placeholder.

## Decision: Webhook tenant resolution

**Decision**: The public webhook controller looks up the
`PaymentIntent`/`Payment` by `provider`+`provider_intent_id` (or
`provider_transaction_id`) from the payload, and reads `tenant_id` from
**that matched row**, never from any field the webhook payload itself
claims about tenancy. If no match is found, the event is stored in
`payment_events` with `processed = false` and quarantined (per the doc's own
"orphan payments" risk note), not silently dropped.

**Rationale**: Directly mirrors `048-shipping-provider-audit`'s
`ShippingWebhookService::ingest()` pattern — trust the signature for
authenticity, but derive tenant scope from the platform's own already-known
mapping (there, `Shipment.tenant_id`; here, `PaymentIntent.tenant_id`), never
from unverified payload fields describing tenancy.

**Alternatives considered**: Trusting a `tenant_id` field the webhook
payload might include — rejected: external payment providers have no
concept of this platform's tenants; any such field would be entirely
client-controllable metadata Payment itself set at intent-creation time
(which is fine to *set*, but the retrieval path should look it up from the
matched row, not re-trust whatever came back, in case of a crafted replay
attempting to target a different tenant's PaymentIntent id collision).

## Decision: `PaymentInitiatorInterface` binding location

**Decision**: `PaymentService implements PaymentServiceInterface,
\Modules\Order\App\Contracts\PaymentInitiatorInterface` — one class
satisfies both contracts. `PaymentServiceProvider::register()` binds
`\Modules\Order\App\Contracts\PaymentInitiatorInterface::class` to
`PaymentService::class` alongside binding `PaymentServiceInterface`.

**Rationale**: Matches the exact pattern `Shipping`'s
`ShippingCalculatorService` already uses for `Cart`'s
`ShippingEstimatorInterface` (`047-shipping-audit`'s reference module) — one
concrete service class satisfying both its own module's interface and a
sibling module's consumer-owned port, bound in its own
`ServiceProvider::register()`.

**Alternatives considered**: A separate thin adapter class implementing only
`PaymentInitiatorInterface` and delegating to `PaymentService` — rejected as
unneeded indirection; `ShippingCalculatorService`'s precedent shows a single
class implementing both interfaces directly is the established, working
pattern in this codebase.

## Decision: Idempotency-key derivation

**Decision**: `payment_events.idempotency_key` is computed as
`"{provider}:{provider_event_id}"` at ingestion time (not the raw
`provider_event_id` alone), since two different providers could
theoretically emit colliding event ids.

**Rationale**: Matches the doc's own `(gateway, event_id)` compound
uniqueness language ("`(gateway, event_id)` unique constraint") while still
using the single `idempotency_key` column already migrated (a computed
composite string, not a compound unique index across two columns) —
simplest correct implementation of the documented rule against the existing
schema.

**Alternatives considered**: A compound unique index on
`(provider, provider_event_id)` instead of the single `idempotency_key`
column — rejected: the column already exists as designed; recomputing a
composite string into it satisfies the same uniqueness guarantee without a
schema change.

## Decision: Test coverage scope

**Decision**: `PaymentServiceTest.php` (gateway CRUD, credential
never-exposed assertion, `PaymentInitiatorInterface::initiate()` binding
proof), `WebhookProcessingTest.php` (signature rejection, idempotent replay
no-op, `payment.succeeded`→`OrderConfirmed`, `payment.failed`→inventory
release + `OrderPaymentFailed`, orphan-event quarantine),
`GatewayCredentialSecurityTest.php` (encrypted storage round-trip, never
serialized in any Resource).

**Rationale**: This is a from-scratch module handling money and external
trust boundaries — full coverage from day one per Principle VII, with the
webhook path weighted most heavily since it's the sole source of truth for
order confirmation.

**Alternatives considered**: None — this is the baseline expected for a
module of this criticality, matching Order's (050) own test-scope decision.
