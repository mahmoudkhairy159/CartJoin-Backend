# [BUG] Paymob callback contract is incompatible

**Module:** Payment
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** partially-fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Gateways/PaymobGateway.php:126-179`
- `Modules/Payment/tests/Feature/WebhookProcessingTest.php:168-190`
- `Modules/Payment/tests/Feature/WebhookProcessingTest.php:219-233`

**Related code:**
- `Modules/Payment/App/Services/PaymentService.php:132-159`
- `Modules/Payment/App/Http/Controllers/Webhook/PaymentWebhookController.php:34-66`

**Related documentation:**
- `documentation/workflows/payment-flow.md:104-112`
- `https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback`
- `https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-for-card-tokens`

**Related specs:**
- `specs/051-payment/spec.md:169-179`

## Description

The live Paymob driver hashes the raw JSON body and assumes a top-level event ID plus synthetic event types such as `TRANSACTION.SUCCESS`. Paymob's documented callback HMAC is SHA-512 over prescribed concatenated callback fields, with transaction outcome carried in callback object fields. The repository's own workflow describes that ordered-field algorithm. The test suite fabricates the driver's assumptions instead of using a captured provider payload.

## Evidence

- `verifyWebhookSignature()` hashes `$rawBody` directly.
- `handleWebhook()` derives outcome from substrings in top-level `type` and event identity from top-level `id`.
- Tests repeat both assumptions and label them Paymob-shaped.
- Paymob's official HMAC documentation requires ordered value concatenation before hashing.

## Expected behavior

A genuine Paymob callback normalizes and verifies using Paymob's published callback schema and HMAC algorithm.

## Actual behavior

Genuine callbacks fail verification or normalize to empty/unknown data, so the authoritative payment result cannot update the platform.

## Why it matters

Paymob can capture real money while the platform leaves the payment/order pending, inventory reserved, and fulfilment blocked.

## Root cause

The integration was built against an invented event-envelope contract and self-referential fixtures rather than provider callback samples.

## Reproduction / Failure scenario

1. Send an official transaction-processed callback with its valid Paymob HMAC.
2. The driver hashes different bytes/fields or cannot find its assumed event type/ID.
3. Ingestion rejects the callback and performs no state transition.

## Suggested direction

Implement canonical transaction-field concatenation and normalize official callback object flags/IDs. Store captured sandbox fixtures and verify them without rewriting/re-encoding signed data.

## Tests required

- Official/sandbox success, decline, refund, and void callback fixtures verify and normalize.
- One-field tampering fails HMAC verification.
- A genuine success fixture confirms the order end to end.
- Raw-body signatures that Paymob would not produce are rejected.

## Affected modules

- Order, Refund, Inventory, Wallet, GiftCard, and Webhook.

## Dependencies / Related findings

- `BUG-001-order-reconciliation-listeners-are-not-registered.md`
- `TEST-001-payment-tests-encode-stale-contracts.md`

## Recommendation

Fix immediately — Paymob callbacks are the only trusted online-payment authority.

## Acceptance criteria

- Verification matches Paymob's published transaction-callback algorithm.
- Normalization uses the real callback schema.
- Captured provider fixtures drive correct success/failure/refund transitions.

## Resolution (2026-08-14)

`PaymobGateway` was rewritten to verify HMAC-SHA512 over the documented ordered `obj` field concatenation (`HMAC_FIELDS`) instead of the raw request body, and `handleWebhook()` now derives outcome from `obj.success/pending/is_refunded/is_voided` and uses `obj.id` as both `provider_event_id` and `provider_transaction_id` instead of an invented top-level envelope. Remaining work: this was implemented from Paymob's publicly documented field order, not verified against a captured sandbox payload — `TEST-001` still needs real Paymob fixtures to close this out with certainty.
