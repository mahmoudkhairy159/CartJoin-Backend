# Payment Module — Implementation

> **Status**: Draft — **amended 2026-08-03** (see Revision History)
> **Spec Type**: IMPLEMENT
> **Phase**: Orders & Payments (Tier 7, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 051
> **Module**: `Modules/Payment/`

## Revision History

| Date | Change |
|---|---|
| 2026-07-10 | Original spec. MVP scoped to a single `CodGateway` driver. |
| 2026-08-03 | **Amended after a comparative review of the Edge platform's money stack.** Scope widened from COD-only to *two gateway kinds*: manual (`cod`, `bank_transfer`) and online (`paymob`). Added REQ-051-006 (manual capture + proof + admin approval), REQ-051-007 (Paymob driver), REQ-051-008 (zero-total settlement), and the schema additions in `data-model.md`. Driver: the original COD-only scope made `052-refund` unbuildable — see that spec's own revision note. Existing requirement IDs and task IDs are unchanged; new work is appended (T036+) so the issued GitHub issues (#706–#740) stay valid. |

## Overview

Payment manages per-tenant gateway configuration, payment intent creation,
transaction records, and capture confirmation.

**A payment's state changes only via the verified authority appropriate to its
gateway's kind** — never via a redirect callback a client could spoof:

| Kind | Drivers | Verified authority |
|---|---|---|
| **online** | `paymob` | A signature-verified provider webhook |
| **manual** | `cod`, `bank_transfer` | An authenticated Tenant Admin action, with `confirmed_by` recorded |

Manual gateways have no webhook and no provider API; treating them as
first-class drivers rather than special cases is what lets the same
`PaymentService` code path, and the same refund machinery in `052`, serve both.

This spec implements Payment as the second module in this tier, consuming
`Order` (050)'s new `PaymentInitiatorInterface` port.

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
across Admin (cross-tenant read-only)/Tenant (gateway config + transaction view
+ manual capture approval)/User (payment initiation, proof upload, own status)
surfaces; a `PaymentGatewayInterface` contract carrying a `capabilities()`
declaration, with three working drivers — `CodGateway` and
`BankTransferGateway` (manual) and `PaymobGateway` (online); signature-verified,
idempotent webhook processing queued through `ProcessPaymentWebhookJob`;
zero-total settlement so fully-discounted orders still reach `paid`; and binds
to `Order` (050)'s `PaymentInitiatorInterface` so checkout's step 7 actually
works end-to-end.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | Initiate payment for own order, upload bank-transfer proof, view own payment status | Own orders |
| Tenant Admin | `tenant-api` | Configure gateway credentials (encrypted), view transactions, approve/reject manual captures | Own tenant |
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

### Webhook-Driven State Transitions (online gateways)

**REQ-051-003**: For an **online** gateway, payment state
(`payments.status`, and by extension the order's `payment_status`) changes
exclusively through signature-verified webhook processing — never through a
redirect/return URL handler, which may only render UI. *(Manual gateways are
governed by REQ-051-006 instead; they have no webhook, so this requirement
does not and cannot apply to them.)*
- Acceptance: An unverifiable webhook payload (bad/missing signature)
  returns 400/403 and writes no state change; a valid `payment.succeeded`
  event fires `OrderConfirmed` (consumed by Order's own event listeners);
  a valid `payment.failed` event fires `OrderPaymentFailed` and releases the
  order's inventory reservation (via `InventoryServiceInterface::releaseReservation()`);
  a redirect/return handler is verified to perform no writes at all.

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

### Manual (Offline) Gateway Capture

**REQ-051-006**: `PaymentGatewayInterface::capabilities()` declares each
driver's `kind` (`online` | `manual`), and `PaymentService` branches on that
declaration — never on a hard-coded provider name. A **manual** driver
(`CodGateway`, `BankTransferGateway`) records an `awaiting_confirmation`
payment with no redirect URL and no provider call. It reaches `paid` only
through an authenticated Tenant Admin action holding
`tenantPermission:payments.capture.confirm`, which **must** persist
`confirmed_by_id`/`confirmed_by_type` — for a manual gateway that record is the
audit substitute for a gateway signature, so it is mandatory, not optional.
`bank_transfer` additionally requires the customer to upload proof
(`awaiting_confirmation → pending_approval`) before approval is offered;
rejection returns the payment to `awaiting_confirmation`, clears the stored
proof, and permits a re-upload without creating a second payment row.
- Acceptance: A manual-gateway checkout returns no redirect URL and leaves the
  order `pending`. Approving without an authenticated tenant-admin actor is
  impossible (no code path sets `paid` without writing `confirmed_by`).
  Approving a manual capture fires `PaymentSucceeded` and confirms the order
  through the **same** reconciliation path an online capture uses — not a
  parallel one. Attempting to approve an *online* gateway's payment is
  rejected. `proof_path` is stored on a private disk and never exposed as a
  public URL in any Resource.

### Paymob Online Driver

**REQ-051-007**: `PaymobGateway` implements the full online path —
`createIntent()` returning a hosted payment URL, HMAC signature verification of
inbound webhooks compared with `hash_equals` (never `==`), and
`refund()` supporting partial amounts with a caller-supplied idempotency key
(the contract `052-refund` calls).
- Acceptance: A tampered webhook body or a mismatched signature is rejected
  with no state change; a genuine `payment.succeeded` webhook drives the order
  to `confirmed` end-to-end; `refund()` accepts an amount below the captured
  total and returns a provider refund reference. Adding Stripe or Tap later
  requires only a new driver class — no change to `PaymentService`, the
  contract, or the schema (verified by the fact that `PaymobGateway` introduces
  no provider-specific branch outside its own class).

### Zero-Total Settlement

**REQ-051-008**: `PaymentService::ensureZeroTotalSettlement(Order $order)`
creates a synthetic `0.00` payment with `provider = system_credit` and
`status = paid` when an order's `grand_total` is `0.00` and no captured payment
exists, so the order reconciles to `paid` through the normal path rather than a
special case in Order's state machine. `system_credit` is never selectable by a
customer nor configurable as a `payment_gateways` row.
- Acceptance: An order with `grand_total = 0.00` (fully covered by coupon, gift
  card, loyalty, or store credit) reaches `payment_status = paid` with no
  gateway call and no redirect. The synthetic payment is labelled
  `system_credit`, **not** `cod` — a report filtered to `cod` collections
  returns no phantom cash. Calling the method twice for the same order creates
  exactly one settlement payment.

## Compliance Gaps

> IMPLEMENT spec — no code exists yet; this section lists doc-vs-architecture inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc describes `Refund` as part of this module, but the actual codebase already has a fully separate `Modules/Refund/` with its own richer schema, matching the backlog's own tier ordering | `documentation/modules/payment.md` vs. actual `Modules/Refund/` migrations and `specs/SPEC-KIT-BACKLOG.md` | Resolved — scope corrected in this spec |
| No `PaymentIntentStatus`/`PaymentStatus`/`PaymentGatewayProvider` backed enums exist despite the doc defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- A checkout's payment step (050's `PaymentInitiatorInterface::initiate()`) resolves to a real `PaymentService` implementation and returns a usable result, for both gateway kinds.
- No payment or order ever transitions to a paid/failed state except via the verified authority for its gateway kind — a signature-verified webhook (online) or an authenticated, recorded tenant-admin action (manual). No redirect handler ever writes state.
- A replayed webhook event never double-processes a payment or double-fires `OrderConfirmed`.
- Gateway credentials are never observable via any API response, in any guard; bank-transfer proof is never served from a public URL.
- A zero-total order reaches `paid` without a gateway, and does so under a label that keeps it out of cash-collection reporting.
- Every hook `052-refund` and the planned `Invoice` module depend on (`payments.refunded_amount`/`refunded_at`, `orders.paid_at`) exists after this spec ships.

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
| `PaymentIntent` | A gateway-side payment attempt tied to one order (online gateways only) | Yes |
| `Payment` | A confirmed (or failed) transaction record; also carries manual-capture proof/approval and the denormalized refund cache | Yes |
| `PaymentEvent` | Raw webhook event log, append-only, idempotency-keyed | Yes |
| `GatewayCapabilities` | Value object returned by each driver (`kind`, `supportsWebhook`, `supportsPartialRefund`, `requiresProof`) — not persisted | n/a |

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
- A manual capture is approved for money that never actually arrived — not preventable in software. Mitigated by requiring and recording `confirmed_by`, so the decision is attributable.
- Two admins approve the same manual capture concurrently — the approval path must be idempotent on an already-`paid` payment (no second `PaymentSucceeded`, no double order confirmation), the same tolerance REQ-051-004 demands of replayed webhooks.
- A bank transfer is rejected after the order's inventory reservation has expired — the reservation is not silently re-created; see the module doc's remaining open decision on whether rejection should expire the reservation immediately or allow a re-upload window.
- `provider_transaction_id` is null for manual and zero-total captures — the `(provider, provider_transaction_id)` unique constraint must tolerate nulls, or every COD order after the first would collide.

## Assumptions

- Per Clarifications (2026-08-03), three drivers ship in this MVP: `CodGateway` and `BankTransferGateway` (manual kind) and `PaymobGateway` (online kind). `PaymentGatewayInterface` is fully defined — including `capabilities()` — so Stripe/Tap drivers can be added later without changing the contract or `PaymentService`.
- The doc's Open Decision #2 ("platform master merchant vs. per-tenant gateway accounts") is already effectively answered by the existing schema — `payment_gateways.tenant_id` is a per-tenant row — so this spec builds per-tenant gateway accounts, consistent with what's already migrated.
- Refund initiation, refund webhooks, and the `refunds` table entirely belong to `052-refund` — this spec exposes only what `052-refund` needs to consume: a way to look up the underlying `Payment` for a given order, the driver's `refund()` + `capabilities()` (so Refund knows whether a leg settles online or manually), and the `payments.refunded_amount`/`refunded_at` cache columns Refund maintains.
- The `orders.paid_at` / `payment_status` enum extension migrations live in *this* module rather than in `Modules/Order`, because Payment is what writes them and `050-order` is already implemented and merged. `Modules/Order`'s own migrations are not reopened.

## Dependencies

- **Requires**: `Order` (050, this same tier — supplies `PaymentInitiatorInterface`), `Inventory` (049, already audited — supplies `releaseReservation()` for the failure path).
- **Enables**: `Refund` (052), `OrderReturn` (053) — both explicitly sequenced after this spec in the tier.

## Out of Scope

- `StripeGateway` and `TapGateway` — deferred. Each is a new driver class only; `PaymobGateway` (REQ-051-007) proves the online path, so no contract or schema work remains for them.
- Refund initiation/workflow — entirely `052-refund`'s scope, per this spec's Compliance Gaps correction. This spec supplies only the driver `refund()` + `capabilities()` and the cache columns Refund maintains.
- Invoices and credit notes — the planned `Invoice` module (spec `076-invoice`, Tier 8). This spec's only obligation to it is leaving `payments.refunded_amount`/`refunded_at` and `orders.paid_at` in place; see `documentation/modules/invoice.md` § Forward-Compatible Hooks.
- Installment payments — designed in `documentation/modules/invoice.md` § Deferred, not built here.
- Settlement/payout allocation for multi-vendor split orders — the doc's own Marketplace scenario explicitly defers this to `SettlementPayout` (058, Tier 8), not this spec.

## Clarifications

### Session 2026-07-10

- Q: Which gateway(s) should this MVP actually implement — a real hosted gateway (Stripe/Tap/Paymob) or COD as a pseudo-gateway? → A: COD only for this MVP — `PaymentGatewayInterface` fully defined so Stripe/Tap/Paymob can be added later without contract changes
  - **Superseded 2026-08-03** — see below.

### Session 2026-08-03 (amendment)

- Q: The COD-only MVP leaves `052-refund` unbuildable (COD has no webhook, but `052` requires webhook confirmation for a refund to reach a terminal state). How far should this spec's gateway scope widen? → A: Ship both kinds. `cod` + `bank_transfer` as one shared **manual** driver kind (no webhook, admin-confirmed capture, out-of-band refund settlement), plus **Paymob** as a real **online** driver that exercises the signature-verified webhook and partial-refund paths end-to-end. Stripe/Tap stay deferred.
- Q: Which module owns the new columns on `orders`/`order_items`, given `050-order` is already implemented and merged? → A: The module that writes them. `orders.paid_at` and the `payment_status` enum extension ship in this spec's migrations; `orders.refunded_total` and the `order_items` refund caches ship in `052-refund`'s. `050-order`'s migrations and issued tasks are not reopened.
- Q: Should a zero-total order's synthetic capture reuse the `cod` label or get its own? → A: Its own — `system_credit`. Reusing `cod` would make every fully-discounted order appear in cash-collection reports as money someone was supposed to have collected.
