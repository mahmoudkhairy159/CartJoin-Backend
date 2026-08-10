# [BUG] Note-only case resolution can hide liability and enable closure

**Module:** Wallet
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletReportingService.php:129-164`
- `Modules/Wallet/App/Services/WalletReportingService.php:258-282`

**Related code:**
- `Modules/Wallet/App/Services/WalletReconciliationService.php:59-178`
- `Modules/Wallet/Database/migrations/2026_08_06_293070_create_wallet_reconciliation_cases_table.php:24-43`

**Related documentation:**
- `documentation/modules/wallet.md:294-299`

**Related specs:**
- `specs/061-wallet/spec.md:307-320`
- `specs/061-wallet/research.md:212-221`

## Description

Any open reconciliation case can be marked resolved with only a note. Resolution does not re-run the invariant, require evidence of external correction, or link a compensating ledger entry. Account closure then trusts cached projections and the absence of open cases.

## Evidence

`resolveCase()` changes status to resolved and records the note. `close()` checks cached `balance`, cached `held_balance`, pending adjustments, and open cases; it does not compare the immutable ledger or active-hold authority. The schema's `compensating_ledger_entry_id` is never populated by this flow.

## Expected behavior

A case should become resolved only after the underlying invariant passes or an authorized, traceable compensation explains the difference. Closure must prove authoritative liability is zero.

## Actual behavior

An operator can resolve a balance-drift case by note and close an account whose cached balance is zero while its ledger still proves non-zero liability.

## Why it matters

The platform can conceal unresolved customer funds and close accounts with outstanding liability, weakening financial reporting and audit evidence.

## Root cause

Case workflow models resolution as an administrative status edit rather than a verified financial state transition.

## Reproduction / Failure scenario

1. Seed a ledger sum of `10.00` with cached account balance `0.00`.
2. Run reconciliation to open a balance-drift case.
3. Resolve the case with a free-text note only.
4. Put the account in closing state with no holds or adjustments.
5. Close succeeds despite the ledger liability.

## Suggested direction

Require resolution type and immutable evidence. Re-run the exact detector under a stable lock/snapshot, or link an approved compensating entry. Make closure verify ledger/hold authorities directly.

## Tests required

- Uncorrected balance drift cannot resolve or close.
- Verified correction resolves the case.
- Compensating entries are linked and exactly once.
- Concurrent reconciliation/closure cannot bypass blockers.

## Affected modules

- AuditLog, Reports, and SettlementPayout.

## Dependencies / Related findings

- `GAP-001-reconciliation-misses-authoritative-links-and-has-no-recovery-workflow.md`
- `BUG-006-reconciliation-can-create-false-cases-during-valid-posting.md`

## Recommendation

Disable case resolution and account closure for drift cases until authoritative verification is enforced.

## Acceptance criteria

- Resolution proves the mismatch no longer exists or references an authorized compensation.
- Closure independently verifies zero ledger and hold liability.
- Resolution evidence identifies actor, method, correlation, and resulting authority state.
