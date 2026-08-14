# [TEST] Payment tests encode stale contracts

**Module:** Payment
**Category:** test
**Severity:** medium
**Priority:** P2
**Status:** open (deferred — see resolution note)
**Confidence:** high

**Location(s):**
- `Modules/Payment/tests/Feature/WebhookProcessingTest.php:168-190`
- `Modules/Payment/tests/Feature/WebhookProcessingTest.php:219-233`
- `Modules/Payment/tests/Feature/ManualCaptureTest.php:60-85`
- `Modules/Payment/tests/Feature/PaymentServiceTest.php:172-187`

**Related code:**
- `Modules/Payment/tests/Feature/GatewayCredentialSecurityTest.php:20-31`
- `phpunit.xml`

**Related documentation:**
- `documentation/workflows/payment-flow.md:104-112`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

The registered suite validates a fabricated Paymob raw-body/event-envelope contract and only tests synchronous ingestion, never queued transitions. Several fixtures are stale: proof success creates a User unrelated to the Order owner; storage fakes `private` while config defaults to `local`; currency tests use nonexistent FK ID 999; and gateway resource coverage executes the enum-cast fatal path. Critical concurrency/order/listener/refund/recovery behavior is absent.

## Evidence

Test helpers explicitly call their synthetic payload Paymob-shaped and hash raw JSON. No test executes ProcessPaymentWebhookJob or asserts effective event registration. Sequential idempotency tests do not model races.

## Expected behavior

Tests use captured provider contracts and exercise the full authenticated/queued/transactional workflow, including failure and concurrency boundaries.

## Actual behavior

Tests can endorse the wrong provider protocol and miss deterministic runtime/production-engine failures.

## Why it matters

Payment regressions reach production despite apparently targeted feature coverage.

## Root cause

Fixtures mirror implementation assumptions instead of independent requirements/provider samples, and SQLite-only happy paths dominate.

## Reproduction / Failure scenario

1. Change nothing in the driver.
2. Compare webhook fixture to Paymob documentation.
3. Suite validates raw-body/signature assumptions that the provider does not use and never processes the queued state transition.

## Suggested direction

Replace external fixtures with captured official sandbox callbacks, add production-engine integration coverage, and test event registration, jobs, concurrency, terminal ordering, recovery, proof workflow, and refund idempotency.

## Tests required

- The regressions listed in every related Payment finding.
- MySQL credential persistence.
- Effective event-map and end-to-end queue assertions.
- HTTP ownership/permission/404 boundaries.

## Dependencies / Related findings

- `BUG-001-order-reconciliation-listeners-are-not-registered.md`
- `BUG-003-paymob-callback-contract-is-incompatible.md`
- `BUG-010-encrypted-gateway-config-is-invalid-mysql-json.md`

## Recommendation

Fix before production — current tests reinforce rather than detect the most severe failures.

## Acceptance criteria

- Provider fixtures are independently sourced and full queue transitions execute.
- Test setup respects ownership, configured disk, and real foreign keys.
- Concurrency/terminal/recovery/refund regressions are covered.

## Resolution (2026-08-14)

Not implemented. The existing `Modules/Payment/tests/Feature/WebhookProcessingTest.php` fixtures now actively encode the *old* (pre-fix) Paymob contract (raw-body HMAC, synthetic `type`/top-level `id`) that `BUG-003`'s fix replaced — those tests will fail against the corrected `PaymobGateway` and need rewriting against the real field-concatenation contract, not just re-running. Per repo instruction this session did not run or modify the test suite ("don't run tests without confirmation," "keep existing files intact"); rewriting ~5 test files with new fixtures, concurrency scenarios, and MySQL-engine coverage is substantial, independent work that should be done and reviewed as its own change, ideally with real captured Paymob sandbox payloads rather than more synthetic ones.
