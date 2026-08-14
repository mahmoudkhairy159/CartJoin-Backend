# [DATA] Financial events dispatch before transaction commit

**Module:** Commission
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Events/OrderItemCommissionCreated.php:7-24`
- `Modules/Commission/App/Events/CommissionReversed.php:7-20`
- `Modules/Commission/App/Events/CommissionAdjustmentCreated.php:7-20`

**Related code:**
- `Modules/Commission/App/Actions/CreateCommissionAdjustmentAction.php:38-64`
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:148-166`

**Related specs:**
- `specs/057-commission/data-model.md:187-189`

## Description

All three financial events are dispatched from inside their database transactions, while the event classes do not implement Laravel's after-commit dispatch contract.

## Evidence

The capture event even claims after-commit delivery in its docblock, but contains only `Dispatchable` and `SerializesModels`. Reversal and manual-adjustment events are structurally identical.

## Expected behavior

Consumers run only after the source financial write commits; rollback emits no externally observable event.

## Actual behavior

Synchronous listeners can observe uncommitted state, and queued delivery configuration can enqueue work for a transaction that later rolls back.

## Why it matters

Future notifications, reports, audit consumers, or payout integrations may act on nonexistent or incomplete financial evidence.

## Root cause

After-commit intent exists only in comments/specs, not executable event semantics.

## Suggested direction

Implement `ShouldDispatchAfterCommit` on domain events or dispatch after the transaction returns. Keep scalar payloads.

## Tests required

- Rollback asserts no event/consumer effect.
- Commit asserts exactly one event after persistence.
- Retry/idempotency does not duplicate events.

## Affected modules

- Notification, AuditLog, Reports, Refund, and SettlementPayout.

## Dependencies / Related findings

- `DATA-001-commission-snapshots-and-adjustments-are-not-append-only.md`

## Recommendation

Make transaction-boundary semantics executable before adding consumers.

## Acceptance criteria

- All Commission financial events dispatch only after successful commit.
- Rolled-back writes produce no consumer-visible event.

## Review status update

Fixed on 2026-08-14. `OrderItemCommissionCreated`, `CommissionReversed`, and `CommissionAdjustmentCreated` now implement Laravel's `ShouldDispatchAfterCommit` contract while preserving scalar payloads.
