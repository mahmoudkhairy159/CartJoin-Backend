# [GAP] Reconciliation misses authoritative links and has no recovery workflow

**Module:** Wallet
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletReconciliationService.php:59-178`
- `Modules/Wallet/App/Services/WalletReconciliationService.php:180-248`

**Related code:**
- `Modules/Wallet/App/Enums/OrderWalletPaymentStatus.php:7-47`
- `Modules/Wallet/App/Support/SourceEventKeyBuilder.php:59-63`
- `Modules/Wallet/Database/migrations/2026_08_06_293070_create_wallet_reconciliation_cases_table.php:24-43`

**Related documentation:**
- `documentation/modules/wallet.md:294-299`

**Related specs:**
- `specs/061-wallet/spec.md:286-290`
- `specs/061-wallet/spec.md:315-320`
- `specs/061-wallet/quickstart.md:191-209`

## Description

Nightly reconciliation checks aggregate projections and selected payment totals but omits several authoritative relationships. Cases can be opened/read/note-resolved, yet there is no investigate/assign/compensate/retry workflow despite defined recovery primitives.

## Evidence

The reconciler does not verify that a captured payment's hold is captured, that hold/payment capture links identify the same debit, that payment `restored_amount` equals allocation restoration, or that each allocation stays within headroom. `RECOVERY_REQUIRED`, `compensating_ledger_entry_id`, and `recoveryOffset()` exist but are unused by a command path.

## Expected behavior

Reconciliation should cover every specified authority pair and route confirmed integration failures through an owned, auditable recovery lifecycle.

## Actual behavior

Relationship corruption can pass reconciliation, while detected cases have no supported remediation other than note-only resolution.

## Why it matters

Finance can neither trust a clean reconciliation run nor repair failures through a controlled exactly-once process.

## Root cause

The implementation delivered case detection/storage before completing the relationship matrix and recovery command model described by its schema and enums.

## Reproduction / Failure scenario

1. Change an allocation so `restored_amount` exceeds its own allocation while aggregate restoration still equals the ledger.
2. Or link a captured payment to a debit not linked by its hold.
3. Run reconciliation.
4. No dedicated case is guaranteed.
5. If manually discovered, no compensation/retry API exists.

## Suggested direction

Implement the complete invariant matrix and a maker-checker recovery service with assignment, investigation, retry, compensation link, and verified resolution states.

## Tests required

- Each documented mismatch independently opens one stable case.
- Per-allocation and payment restoration headroom are checked.
- Hold/payment/debit link inconsistencies are detected.
- Retry/compensation is exactly once and auditable.

## Affected modules

- Order, Refund, AuditLog, and Reports.

## Dependencies / Related findings

- `BUG-005-note-only-case-resolution-can-hide-liability-and-enable-closure.md`
- `DATA-001-financial-invariants-and-order-linkage-are-not-database-enforced.md`

## Recommendation

Treat reconciliation as an authoritative control surface, not only an aggregate drift report.

## Acceptance criteria

- The complete spec 061 reconciliation matrix is implemented.
- Recovery cases have owned investigate/assign/retry/compensate/verify transitions.
- Every corrective effect is linked, exactly once, and audited.
