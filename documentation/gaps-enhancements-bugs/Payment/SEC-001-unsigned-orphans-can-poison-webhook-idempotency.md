# [SEC] Unsigned orphans can poison webhook idempotency

**Module:** Payment
**Category:** sec
**Severity:** high
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:146-198`
- `Modules/Payment/Database/migrations/2026_06_20_210300_create_payment_events_table.php:11-25`
- `Modules/Payment/routes/webhook.php:22-28`

**Related code:**
- `Modules/Payment/App/Repositories/PaymentEventRepository.php:23-30`
- `Modules/Payment/App/Http/Controllers/Webhook/PaymentWebhookController.php:34-66`

**Related documentation:**
- `documentation/modules/payment.md:518-543`
- `documentation/business-rules.md:98-102`

**Related specs:**
- `specs/051-payment/spec.md:125-134`

## Description

Ingestion checks the globally unique `provider:event_id` before resolving tenant or verifying a signature. When references match no payment, it deliberately stores the unsigned payload as an orphan using that same unique key. A forged orphan can therefore reserve a future legitimate event's idempotency key. The genuine signed event is later acknowledged as an existing replay before signature/payment resolution and never dispatched.

## Evidence

- Existing-key lookup precedes payment resolution and signature verification.
- Unmatched payloads are persisted without a signature.
- `idempotency_key` is globally unique and omits tenant/account identity.
- Orphans are permanently unprocessed and have no retention job; the public endpoint permits 500 requests/minute.

## Expected behavior

Untrusted quarantine data cannot suppress a future verified event, and dedupe identity is scoped to the verified merchant/account context.

## Actual behavior

Unsigned input occupies the authoritative dedupe namespace and can also amplify permanent raw-payload storage.

## Why it matters

An attacker who knows or predicts an event ID can make the platform acknowledge but ignore the real capture notification, leaving paid orders unfulfilled.

## Root cause

Quarantine and verified event processing share one uniqueness namespace before the trust boundary is established.

## Reproduction / Failure scenario

1. Post an unsigned payload with an unmatched transaction and chosen event ID.
2. Payment stores an orphan with `paymob:{id}` and returns 200.
3. Post the legitimate signed event with the same ID.
4. Payment returns 200 at the replay check and never processes it.

## Suggested direction

Separate untrusted quarantine identity/storage from verified event dedupe. Resolve account/tenant and verify before claiming the authoritative key; add bounded payload size, retention, and purge policy.

## Tests required

- An unsigned orphan cannot suppress a later verified event with the same provider ID.
- Separate tenant merchant accounts cannot collide.
- Concurrent verified duplicates dispatch once.
- Orphan retention/size limits are enforced.

## Affected modules

- Order, Refund, Webhook, and platform operations.

## Dependencies / Related findings

- `BUG-013-webhook-sweeper-cannot-recover-intent-only-events.md`

## Recommendation

Fix immediately — unauthenticated input can suppress the trusted payment authority.

## Acceptance criteria

- Only verified events can claim authoritative idempotency keys.
- Quarantined payloads have isolated keys and a bounded lifecycle.
- Genuine signed callbacks cannot be acknowledged without being queued or already completed.

## Resolution (2026-08-14)

`PaymentService::handleWebhook()` now resolves the Payment (and therefore the tenant) before any idempotency lookup, quarantines unmatched payloads under a structurally disjoint `orphan:{provider}:{event_id}` key, and only checks/claims the authoritative `{tenant_id}:{provider}:{event_id}` key after signature verification succeeds — so an unsigned orphan can never suppress a later verified event. A concurrent duplicate insert on either namespace is now tolerated (`createEventIdempotently()` catches the unique-constraint race) instead of 500ing. Not addressed: bounded payload size/retention/purge policy for orphan rows — that belongs with `GAP-002`'s reconciliation surface.
