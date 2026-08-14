# [BUG] Full reversals do not mark commission reversed

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:143-155`

**Related specs:**
- `specs/057-commission/data-model.md:191-198`

## Description

After persisting a reversal as a negative adjustment, status arithmetic adds the positive reversal magnitude to the already-negative total instead of subtracting it.

## Evidence

`newRemaining = commission + (alreadyReversed + reversalAmount)`. On a first full reversal of 10.00, the expression yields 20.00, so the row is not marked `REVERSED`.

## Expected behavior

Remaining commission equals original commission plus all signed eligible reversal adjustments, including the newly stored negative row.

## Actual behavior

Fully clawed-back commissions commonly remain `PENDING` or `AVAILABLE` and can continue to appear settlement-eligible.

## Why it matters

Lifecycle status misrepresents vendor earnings and can cause downstream settlement/reporting to treat fully reversed commission as payable.

## Root cause

The code mixes a positive command magnitude with signed ledger arithmetic.

## Reproduction / Failure scenario

Create a 10.00 commission, fully refund it, and reload the commission. The adjustment is -10.00 but status does not become `REVERSED`.

## Suggested direction

Compute status from authoritative signed adjustment totals after insertion, under the same transaction and lock used for the cap.

## Tests required

- First full reversal changes status to `REVERSED`.
- Multiple partial reversals change status exactly when headroom reaches zero.
- Settled rows follow an explicitly documented compensating path.

## Affected modules

- Refund, SettlementPayout, and Reports.

## Dependencies / Related findings

- `BUG-002-concurrent-refunds-can-jointly-over-reverse-commission.md`

## Recommendation

Fix before relying on commission status for payout eligibility.

## Acceptance criteria

- Status is derived from signed authoritative values.
- Full and cumulative reversal tests assert both ledger amount and status.

## Review status update

Fixed on 2026-08-14. Reversal status is now derived from the signed eligible reversal total after the adjustment is stored, and the full-refund feature test asserts the `REVERSED` status.
