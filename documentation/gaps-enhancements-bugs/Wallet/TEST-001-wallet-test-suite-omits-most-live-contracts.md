# [TEST] Wallet test suite omits most live contracts

**Module:** Wallet
**Category:** test
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/tests/Feature/WalletTenantIsolationTest.php:1-74`
- `Modules/Wallet/tests/Unit/WalletRefundServiceTest.php:1-157`
- `Modules/Wallet/tests/Unit/WalletOrderAllocationServiceTest.php:1-164`

**Related code:**
- `phpunit.xml`
- `specs/061-wallet/tasks.md:103-138`
- `specs/061-wallet/tasks.md:176-177`
- `specs/061-wallet/tasks.md:209-269`

**Related documentation:**
- `documentation/modules/wallet.md:301-310`

**Related specs:**
- `specs/061-wallet/research.md:235-244`

## Description

Only six Wallet test files exist for a broad financial module. Checked tasks claim many absent checkout, concurrency, refund integration, adjustment, lifecycle, reconciliation, reporting, export, job, and HTTP suites.

## Evidence

The live tree contains account, ledger, allocation, refund, schema, and isolation tests only. `WalletTenantIsolationTest` exercises services/repositories rather than guards, permissions, requests, and response semantics. Refund tests use narrow single-line or empty-item data, and allocation tests bypass the real Order mapper.

## Expected behavior

The registered PHPUnit suite should verify all critical financial invariants and the public HTTP/background integration contracts, including concurrency and recovery.

## Actual behavior

The identified monetary, exception, reconciliation, export, lifecycle, listener, audit, and notification defects are not protected by executable regression coverage.

## Why it matters

Checked task status gives false confidence, and high-risk changes can regress value conservation or tenant/API semantics unnoticed.

## Root cause

Spec task completion was recorded against intended files rather than reconciled with the live repository and end-to-end integration boundaries.

## Reproduction / Failure scenario

1. List `Modules/Wallet/tests`: only six files exist.
2. Compare with checked task paths such as `WalletConcurrencyTest`, `WalletRefundIntegrationTest`, `WalletReconciliationServiceTest`, and `WalletExportTest`.
3. Those files are absent.
4. Service-only isolation tests cannot expose HTTP 500 or permission-envelope defects.

## Suggested direction

Restore an evidence-based test matrix tied to each invariant and finding. Mark absent tasks incomplete until their live files and assertions exist.

## Tests required

- HTTP guard/permission/wrong-tenant/validation tests.
- Mixed-tender/refund conservation and real Order mapping tests.
- Checkout, lifecycle, adjustment, reconciliation, export/job/listener concurrency tests.
- Audit, notification, recovery, and database-constraint tests.

## Affected modules

- Payment, Order, Refund, Notification, and queue/storage integration.

## Dependencies / Related findings

- All Wallet critical/high findings in this report.

## Recommendation

Prioritize regression tests with each financial fix; do not treat checked task boxes as proof of coverage.

## Acceptance criteria

- Every live Wallet surface and spec invariant maps to an existing test.
- Critical monetary and settlement failure scenarios have integration/concurrency coverage.
- Spec task status matches the repository.
- Tests are run only with explicit user approval.
