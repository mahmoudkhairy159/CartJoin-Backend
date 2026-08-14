# [BUG] Manual adjustments distort refund clawback caps

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Repositories/CommissionAdjustmentRepository.php:23-31`
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:94-106`

**Related code:**
- `Modules/Commission/App/Enums/CommissionAdjustmentType.php:14-32`

**Related specs:**
- `specs/057-commission/spec.md:181-192`

## Description

Refund headroom sums every adjustment linked to a commission, regardless of type or sign. That includes manual, goodwill, and correction entries, not only refund/return clawbacks.

## Evidence

A positive manual adjustment raises the calculated cap; a negative correction consumes it. Neither reflects how much original commission has been refunded.

## Expected behavior

The refund cap is based only on signed `REFUND` and `RETURN` reversal entries, while other adjustments remain independent compensating ledger entries.

## Actual behavior

Authorized manual corrections can permit over-reversal or prematurely prevent a legitimate refund clawback.

## Why it matters

Separate financial concepts become coupled, producing incorrect vendor liability even without concurrency or tenant attacks.

## Root cause

The repository method is named for reversals but applies no reversal-type predicate or tenant scope.

## Reproduction / Failure scenario

Link a +5.00 goodwill adjustment to a 10.00 commission, then fully refund the line. The cap becomes 15.00 rather than 10.00.

## Suggested direction

Filter reversal aggregates to system-generated refund/return types, assert negative signs, and require tenant/commission scope.

## Tests required

- Positive and negative manual entries do not affect refund cap.
- Refund and return entries cumulatively cap at original commission.
- Corrupt positive reversal rows fail reconciliation.

## Affected modules

- Refund and SettlementPayout.

## Dependencies / Related findings

- `BUG-001-cross-tenant-adjustment-links-corrupt-reversal-headroom.md`
- `BUG-002-concurrent-refunds-can-jointly-over-reverse-commission.md`

## Recommendation

Separate clawback aggregation from general adjustment aggregation.

## Acceptance criteria

- Only eligible system reversal types consume headroom.
- Manual/correction/goodwill entries cannot change cap calculations.

## Review status update

Fixed on 2026-08-14. `sumReversedFor()` now filters by tenant, negative amount, and the system refund/return adjustment types only. A regression test covers a linked manual adjustment that must not increase refund reversal headroom.
