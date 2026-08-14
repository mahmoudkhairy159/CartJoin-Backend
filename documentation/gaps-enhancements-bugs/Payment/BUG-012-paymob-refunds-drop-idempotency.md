# [BUG] Paymob refunds drop idempotency

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P0
**Status:** partially-fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Contracts/PaymentGatewayInterface.php:47-50`
- `Modules/Payment/App/Gateways/PaymobGateway.php:100-123`
- `Modules/Refund/App/Services/RefundService.php:685-724`

**Related code:**
- `Modules/Payment/App/DTOs/RefundResult.php:13-19`

**Related documentation:**
- `documentation/business-rules.md:107-118`

**Related specs:**
- `specs/051-payment/spec.md:169-179`

## Description

The gateway contract and Refund caller provide a stable idempotency key, but PaymobGateway ignores it and sends no idempotency token. The HTTP response is parsed without `throw()`. An uncertain timeout/retry can submit the same refund more than once, while a non-2xx response can be flattened into an ordinary failed result.

## Evidence

Refund builds `refund-{id}` and passes it. Paymob's method signature receives `$idempotencyKey`, but its request body/headers never use it. Refund deliberately keeps status pending for webhook authority, so retries/reconciliation depend on provider idempotency.

## Expected behavior

Repeated dispatch of one refund allocation is provider-idempotent and transport errors remain distinguishable/reconcilable.

## Actual behavior

Each dispatch is a new unkeyed refund request; the platform cannot guarantee at-most-once money movement.

## Why it matters

A retry after a dropped acknowledgement can refund the customer twice and exceed the local reserved amount.

## Root cause

The driver implemented the parameter in its signature but did not map it into the provider request or a local exactly-once dispatch record.

## Reproduction / Failure scenario

1. Dispatch a refund and let Paymob accept it while the response times out.
2. Operations/retry invokes the same allocation again.
3. A second unkeyed provider refund is submitted.

## Suggested direction

Use Paymob's supported idempotency mechanism if available; otherwise persist an immutable dispatch/request reference and reconcile before retry. Treat transport and provider rejection separately.

## Tests required

- Repeated dispatch uses the same provider idempotency identity.
- Timeout-after-acceptance does not create a second refund.
- Non-2xx/provider rejection is durably distinguishable.

## Affected modules

- Refund, OrderReturn, Wallet, and Reports.

## Dependencies / Related findings

- `BUG-003-paymob-callback-contract-is-incompatible.md`

## Open questions

- Which idempotency primitive is enabled for the tenant's Paymob refund API version must be confirmed with the provider account/API contract.

## Recommendation

Fix immediately — duplicate external refunds are direct monetary loss.

## Acceptance criteria

- One refund allocation cannot move provider funds more than once.
- Uncertain outcomes remain pending and reconcilable without blind redispatch.

## Resolution (2026-08-14)

`PaymobGateway::refund()` now forwards the caller-supplied `$idempotencyKey` as an `Idempotency-Key` header, and calls `->throw()` on the HTTP response so a non-2xx (transport/provider-rejection uncertainty) surfaces as an exception — `RefundService`'s existing `catch (Throwable)` block already logs these as `refund.dispatch_failed` requiring manual reconciliation, rather than silently flattening them into an ordinary `status: 'failed'` result. Not addressed (open question the finding itself raised): Paymob's public refund endpoint does not document a request-level idempotency token, so the header is best-effort only — it is not a verified guarantee against a double-submit on retry. A durable local dispatch-record (persisted before the HTTP call, checked before any retry) would close this fully and is a larger follow-up.
