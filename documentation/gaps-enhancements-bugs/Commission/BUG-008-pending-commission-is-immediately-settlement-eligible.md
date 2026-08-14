# [BUG] Pending commission is immediately settlement-eligible

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** partially-fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:106-125`
- `Modules/Commission/App/Queries/CommissionSettlementQuery.php:65-75`

**Related code:**
- `Modules/Commission/App/Queries/CommissionSettlementQuery.php:84-96`
- `Modules/SettlementPayout/App/Services/SettlementGenerationService.php:132-168`

**Related specs:**
- `specs/057-commission/spec.md:212-213`
- `specs/057-commission/data-model.md:191-198`

## Description

Capture creates `PENDING` rows, no production path promotes them to `AVAILABLE`, yet settlement source enumeration and `markSettled()` both include `PENDING`.

## Evidence

SettlementPayout consumes these sources and closes them transactionally. The documented availability/settlement-window transition is bypassed rather than implemented.

## Expected behavior

Only `AVAILABLE` commission that has passed the defined maturity/return-window policy is eligible for settlement and transition to `SETTLED`.

## Actual behavior

Newly captured pending commission can be included in an ad-hoc or scheduled statement immediately.

## Why it matters

Vendors may be paid before refund/return exposure matures, forcing later negative carry-forward or unrecoverable payouts.

## Root cause

The status enum was added without an availability scheduler/policy, and settlement widened its input to keep the integration functional.

## Reproduction / Failure scenario

Capture a commission and immediately generate a settlement covering today. The pending row becomes a settlement line and is marked settled.

## Suggested direction

Define one authoritative eligibility timestamp/policy, promote rows idempotently to `AVAILABLE`, and restrict settlement sources/updates to that state.

## Tests required

- Pending rows are excluded.
- Mature rows become available exactly once.
- Refund-window and timezone boundaries are deterministic.

## Affected modules

- SettlementPayout, Refund, OrderReturn, and Settings.

## Dependencies / Related findings

- `BUG-003-full-reversals-do-not-mark-commission-reversed.md`

## Recommendation

Do not release payouts from Commission until eligibility is explicit.

## Acceptance criteria

- Settlement queries select only `AVAILABLE` rows.
- A tested process owns `PENDING → AVAILABLE`.
- Availability policy is snapshotted/auditable.

## Review status update

Partially fixed on 2026-08-14. `CommissionSettlementQuery` now selects and marks only `AVAILABLE` commission rows, and pending-row exclusion has feature coverage. The separate audited `PENDING -> AVAILABLE` maturity policy/process is still not implemented.
