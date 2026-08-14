# [TEST] Refund tests encode stale and incomplete contracts

**Module:** Refund
**Category:** test
**Severity:** medium
**Priority:** P2
**Status:** partially-fixed (2026-08-14)
**Confidence:** high

**Location(s):** `Modules/Refund/tests/Feature/RefundAllocationTest.php:86-100`, `Modules/Refund/tests/Feature/RefundServiceTest.php:30-49`, `Modules/Refund/tests/Feature/RefundConcurrencyTest.php:40-63`, `Modules/Refund/tests/Feature/RefundWebhookTest.php:114-148`
**Related code:** `Modules/GiftCard/tests/Feature/GiftCardRestorationTest.php:18-24`, `Modules/Refund/App/Services/RefundService.php:369-423`, `Modules/Refund/App/Services/RefundService.php:728-803`
**Related documentation:** `documentation/modules/refund.md:220-246`
**Related specs:** `specs/052-refund/research.md:76-92`, `specs/052-refund/spec.md:228-243`, `specs/061-wallet/tasks.md:176-190`

## Description

The Refund test suite contains assertions for an obsolete wallet-unavailable contract and lacks realistic coverage of the module's highest-risk behavior: concurrent allocation, webhook correlation, mixed-tender restoration, and non-atomic downstream cascades.

## Evidence

- Two Refund tests still expect wallet refunds to be rejected even though the live service now accepts Wallet as a destination.
- The named concurrency test performs sequential operations rather than overlapping transactions or workers.
- Webhook coverage exercises a single exact refund and does not test mismatched provider references, newest-pending fallback, duplicates, or out-of-order delivery.
- The GiftCard restoration test checks a direct amount boundary but does not construct the mixed external-payment, GiftCard, and Wallet checkout required to validate tender allocation.
- No tests prove that GiftCard or Commission failures leave a confirmed Refund terminal state intact.

## Expected behavior

Tests should reflect the current supported contract and reproduce the financial, concurrency, and integration failure modes that can cause duplicate compensation or ledger inconsistency.

## Actual behavior

Some tests validate removed behavior, while critical paths are either represented by sequential simulations or not covered.

## Why it matters

The suite can pass while severe production defects remain, and stale assertions discourage correct Wallet integration work.

## Root cause

Later GiftCard, Wallet, Commission, and webhook integrations changed the effective Refund contract without a coordinated update of Refund's feature tests and fixtures.

## Reproduction / Failure scenario

1. Run only the existing conceptual scenarios against a simple single-payment order.
2. The suite never creates a real mixed-tender order or races two allocations.
3. Overcompensation, fallback webhook correlation, and downstream rollback behavior remain undetected.

## Suggested direction

Replace obsolete assertions with current behavior tests and add deterministic integration fixtures for mixed tenders, real concurrency or lock contention, duplicate/out-of-order webhooks, provider-reference mismatches, and after-commit failure isolation.

## Tests required

- Current Wallet-destination acceptance and accounting tests.
- Mixed external, GiftCard, and Wallet tender refund tests for partial and full refunds.
- Concurrent refund allocation tests using independent database connections or workers.
- Exact, missing, duplicate, mismatched, and out-of-order webhook tests.
- Commission and GiftCard failure-isolation tests.
- Rounding property tests across many small refund lines.

## Dependencies / Related findings

- `BUG-001-mixed-tender-refunds-can-overcompensate-customers.md`
- `BUG-002-downstream-failures-can-roll-back-confirmed-refunds.md`
- `BUG-003-webhooks-can-settle-the-wrong-refund.md`
- `BUG-008-rounding-can-exceed-a-line-balance.md`

## Recommendation

Regenerate the Refund test matrix from the current cross-module contract before treating the module as financially production-ready.

## Acceptance criteria

- No Refund test expects a currently supported destination to be unavailable.
- Mixed-tender tests prove each original tender is restored exactly once and within its original share.
- Concurrency tests execute overlapping operations and prove aggregate headroom cannot be exceeded.
- Webhook tests prove only exact, uniquely correlated refunds can transition.
- Downstream integration failures cannot roll back a confirmed terminal Refund state.
- The regression suite covers every critical and high Refund finding in this audit.

## Resolution (2026-08-14) — partial

Fixed the stale wallet-unavailable assertions
(`RefundAllocationTest::test_wallet_method_throws_feature_unavailable` →
`test_wallet_method_settles_via_internal_destination`;
`RefundServiceTest::test_wallet_method_passes_validation_then_returns_feature_unavailable`
→ `test_wallet_method_creates_a_succeeded_wallet_destination_refund`) and
added regression coverage for every finding fixed in this pass:
`test_cent_scale_rounding_never_exceeds_a_line_balance` (`BUG-008`),
`test_invalid_line_rejects_the_whole_command` (`BUG-005`),
`test_zero_amount_refund_is_rejected` (`API-001`),
`test_idempotency_key_replay_returns_the_same_legs` (`BUG-004`),
`ManualSettlementTest`'s three withdraw tests (`BUG-007`), and
`VendorRefundScopingTest::test_product_deletion_does_not_hide_the_vendors_historical_refund`
(`AUTH-001`).

**Not done in this pass:** the concurrency, webhook-correlation,
mixed-tender-restoration, and downstream-failure-isolation coverage this
finding calls for targets `BUG-001`/`BUG-002`/`BUG-003`, which remain open
and require the spec-kit pipeline before implementation — tests for
behavior that doesn't exist yet weren't fabricated. Tests were written but
not executed, per repository instruction (confirm with `php artisan test
Modules/Refund`).
