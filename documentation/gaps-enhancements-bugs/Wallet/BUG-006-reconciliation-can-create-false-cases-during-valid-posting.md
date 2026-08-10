# [BUG] Reconciliation can create false cases during valid posting

**Module:** Wallet
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletReconciliationService.php:59-178`

**Related code:**
- `Modules/Wallet/App/Services/WalletLedgerService.php:38-145`

**Related documentation:**
- `documentation/modules/wallet.md:294-299`

**Related specs:**
- `specs/061-wallet/spec.md:315-320`
- `specs/061-wallet/quickstart.md:191-209`

## Description

Reconciliation reads account projections, ledger totals, hold totals, payments, allocations, and restoration totals in separate statements without a stable snapshot or account lock.

## Evidence

`reconcileAccount()` fetches the account first and then performs multiple independent repository and `DB::table` queries. A legitimate posting can commit between those reads, producing a mixed-time comparison that is internally inconsistent.

## Expected behavior

One reconciliation decision must compare authorities as of one coherent database state or detect concurrent mutation and retry.

## Actual behavior

Normal ledger/hold/refund activity can create or reopen a drift case even though the system is consistent before and after the posting.

## Why it matters

False finance incidents consume operator time, can block account closure, and undermine confidence in real reconciliation alerts.

## Root cause

The reconciler has no transaction isolation strategy, projection version, or lock compatible with Wallet mutation ordering.

## Reproduction / Failure scenario

1. Reconciliation reads account balance `10.00`.
2. A valid credit commits ledger and account balance `15.00`.
3. Reconciliation reads ledger sum `15.00`.
4. It opens a `5.00` balance-drift case although no persistent drift exists.

## Suggested direction

Use a stable database snapshot or lock the account following the same ordering as financial mutations. Alternatively, compare a projection version before/after and retry when it changes.

## Tests required

- Concurrent credit/debit/hold/refund posting creates no false case.
- Real seeded drift still creates one stable case.
- Retry behavior is bounded and deadlock-safe.
- Repeated runs do not duplicate cases.

## Affected modules

- Reports and operational alerting.

## Dependencies / Related findings

- `BUG-005-note-only-case-resolution-can-hide-liability-and-enable-closure.md`

## Recommendation

Define reconciliation snapshot semantics before using cases as closure blockers.

## Acceptance criteria

- Each comparison uses one coherent authority state.
- Concurrent legitimate mutations retry or are observed consistently.
- False cases are not created or reopened under supported concurrency.
