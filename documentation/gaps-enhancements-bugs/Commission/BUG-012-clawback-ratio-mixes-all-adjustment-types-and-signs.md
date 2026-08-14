# [BUG] Clawback ratio mixes all adjustment types and signs

**Module:** Commission
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Queries/ClawbackRatioQuery.php:15-37`

**Related code:**
- `Modules/Commission/App/Enums/CommissionAdjustmentType.php:14-32`

**Related specs:**
- `specs/057-commission/spec.md:215-215`

## Description

The ratio sums every signed adjustment and removes one leading minus sign. It does not restrict the numerator to refund/return clawbacks.

## Evidence

Positive goodwill is reported as clawback; positive and negative manual entries can cancel actual refunds. If the net sum is positive, `ltrim('-', ...)` leaves it positive and still labels it clawback.

## Expected behavior

Clawback ratio uses the absolute magnitude of eligible negative refund/return adjustments over an explicitly defined commission denominator.

## Actual behavior

Unrelated corrections and goodwill manipulate the operational KPI.

## Why it matters

Finance and marketplace-risk decisions are based on a metric that can understate or overstate refund exposure.

## Root cause

General adjustment totals were reused as a semantic clawback total.

## Suggested direction

Filter eligible types/signs, define period attribution and denominator states, and return separate manual-adjustment metrics.

## Tests required

- Mixed adjustment types and signs.
- Zero denominator and cross-period reversals.
- Refund/return-only numerator.

## Affected modules

- Reports, Refund, and SettlementPayout.

## Dependencies / Related findings

- `BUG-004-manual-adjustments-distort-refund-clawback-caps.md`

## Recommendation

Correct the KPI contract before exposing it to dashboards.

## Acceptance criteria

- Non-clawback adjustment types do not affect the ratio.
- Numerator sign handling is explicit and tested.

## Review status update

Fixed on 2026-08-14. `ClawbackRatioQuery` now uses only negative refund/return adjustments and converts their signed total into an explicit positive clawback numerator.
