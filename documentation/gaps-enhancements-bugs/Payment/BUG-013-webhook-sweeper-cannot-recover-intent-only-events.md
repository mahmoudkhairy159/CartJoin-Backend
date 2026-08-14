# [BUG] Webhook sweeper cannot recover intent-only events

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:242-263`
- `Modules/Payment/App/Jobs/RetryFailedPaymentWebhooksJob.php:83-113`
- `bootstrap/app.php:162-168`

**Related code:**
- `Modules/Payment/App/Jobs/ProcessPaymentWebhookJob.php:48-64`
- `Modules/Payment/App/Repositories/PaymentIntentRepository.php:39-43`

**Related documentation:**
- `documentation/modules/payment.md:552-581`

**Related specs:**
- `specs/051-payment/spec.md:125-134`

## Description

Initial webhook ingestion resolves by provider transaction ID and then provider intent ID. The scheduled sweeper re-normalizes old events but resolves only by transaction ID. If the original job fails before persisting the provider transaction reference, an intent-resolved event can never be redispatched by the safety net.

## Evidence

- The live scheduler correctly fans the sweeper out every five minutes.
- Initial resolution has two branches.
- Sweeper `resolvePayment()` has only the transaction branch and returns null otherwise.

## Expected behavior

Every verified unprocessed event accepted by ingestion remains resolvable by the recovery job through the same identity rules.

## Actual behavior

The sweeper repeatedly logs an unresolvable event and leaves it unprocessed forever.

## Why it matters

Provider money can be captured while the local order remains pending after ordinary queue exhaustion.

## Root cause

Recovery duplicated only half of the canonical webhook resolver instead of reusing it/persisting the resolved payment identity.

## Reproduction / Failure scenario

1. Accept a callback containing provider intent ID before transaction ID is stored locally.
2. Let `ProcessPaymentWebhookJob` exhaust retries.
3. The scheduled sweeper cannot find the Payment and never redispatches it.

## Suggested direction

Persist the resolved payment ID on the event or share one tenant-aware resolver supporting both references; add terminal incident/escalation after bounded failures.

## Tests required

- Sweeper recovers transaction- and intent-resolved events.
- Tenant context is retained during fan-out/retry.
- Permanently unresolvable events create a reconciliation incident.

## Affected modules

- Order and platform operations.

## Dependencies / Related findings

- `BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md`
- `GAP-002-finance-reconciliation-surface-is-missing.md`

## Recommendation

Fix before production — the documented safety net loses a valid class of captured payments.

## Acceptance criteria

- Recovery uses the same resolver as ingestion or a persisted payment identity.
- Every verified event either completes or enters an actionable reconciliation state.

## Resolution (2026-08-14)

`PaymentService::resolvePaymentFromWebhook()` (transaction-ID first, intent-ID second) is now exposed on `PaymentServiceInterface` as `resolvePaymentFromNormalizedWebhook()`. `RetryFailedPaymentWebhooksJob` was rewritten to call it instead of its own transaction-ID-only duplicate, so an event that only ever carried a provider intent reference is now recoverable by the sweeper. Not addressed: no dedicated "permanently unresolvable → reconciliation incident" escalation was added — an event that still can't resolve after the sweeper runs is logged but not escalated; that belongs with `GAP-002`.
