# [BUG] Expired adjustments remain pending

**Module:** Wallet
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Resolution:** `WalletAdjustmentService::approve()` no longer throws inside
the transaction that persists the `EXPIRED` transition. The transaction now
completes normally (setting `$expired = true` and returning), and the
`WalletStateConflictException` is thrown only after the transaction commits.
Every attempt against an already-expired request now durably lands in
`EXPIRED` on the first approval attempt. A separate bounded scheduled expiry
sweep (for requests nobody ever attempts to decide) was not added — that
remains open as a smaller follow-up.

**Location(s):**
- `Modules/Wallet/App/Services/WalletAdjustmentService.php:105-125`

**Related code:**
- `Modules/Wallet/App/Services/WalletReportingService.php:258-275`

**Related documentation:**
- `documentation/modules/wallet.md:240-260`

**Related specs:**
- `specs/061-wallet/spec.md:294-311`

## Description

Approval marks an expired pending adjustment as expired and immediately throws inside the same database transaction. The exception rolls the status update back.

## Evidence

Lines 122-124 update status and then throw `WalletStateConflictException` inside the transactional closure. No separate expiration sweep for pending adjustments exists, while account closure counts pending requests as blockers.

## Expected behavior

An expired request should persist a terminal EXPIRED state and cease blocking lifecycle operations.

## Actual behavior

Every attempted decision leaves the row PENDING, so it can remain indefinitely undecidable and continue blocking account closure.

## Why it matters

Operators cannot cleanly retire stale commands, and customers may be unable to close otherwise empty Wallet accounts.

## Root cause

The code tries to commit a state transition and signal rejection by throwing within one transaction.

## Reproduction / Failure scenario

1. Create a pending adjustment with an expired timestamp.
2. Approve it as a different actor.
3. The service updates EXPIRED and throws.
4. Transaction rollback restores PENDING.
5. Repeating the operation never advances the request.

## Suggested direction

Persist expiration in a transaction that completes, then return/throw after commit; also add a bounded scheduled expiry sweep.

## Tests required

- Approval of an expired request persists EXPIRED.
- Concurrent expiry/approval has one terminal winner.
- Expired requests do not block closure.
- Expiry is idempotent and audited.

## Affected modules

- TenantAdmin and account lifecycle operations.

## Dependencies / Related findings

- `TEST-001-wallet-test-suite-omits-most-live-contracts.md`

## Recommendation

Separate the persisted terminal transition from the HTTP/domain rejection signal.

## Acceptance criteria

- Expired requests cannot remain pending after detection.
- Expiration is durable, attributable, and race-safe.
- Account closure counts only genuinely live adjustment requests.
