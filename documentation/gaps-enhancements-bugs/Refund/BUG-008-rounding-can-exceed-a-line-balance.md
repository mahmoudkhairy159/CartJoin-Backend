# [BUG] Rounding can exceed a line balance

**Module:** Refund
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Services/RefundService.php:202-263`
- `Modules/Refund/App/Services/RefundService.php:360-423`

**Related code:**
- `Modules/Refund/App/Services/RefundService.php:460-487`
- `Modules/Refund/Tests/Feature/ManualSettlementTest.php:172-196`

**Related documentation:**
- `documentation/modules/refund.md:196-208`
- `documentation/modules/refund.md:431-460`

**Related specs:**
- `specs/052-refund/spec.md:200-213`

## Description

The last line absorbs a leg's rounding remainder without being capped to that line's remaining refundable balance.

## Evidence

Non-last proportional shares are truncated to two decimals and zero shares are skipped. The last share is the whole remaining leg amount. No comparison limits it to `line['balance']`. Current tests use `10.00` across large lines and do not exercise cent-scale partial allocations.

## Expected behavior

Remainder absorption must preserve both header equality and every line's individual headroom.

## Actual behavior

With three `0.01` balances and a `0.02` refund, early shares round to `0.00`; the last line receives `0.02`, twice its balance.

## Why it matters

RefundItem tax, quantity, vendor commission, tender restoration, and credit-note attribution can exceed the purchased/refundable value of one line even though the header total is valid.

## Root cause

The algorithm guarantees only `SUM(items) = header`, not the simultaneous per-line upper-bound invariant after rounding.

## Reproduction / Failure scenario

1. Create three eligible lines with `0.01` remaining each.
2. Request a `0.02` refund across all three.
3. Two proportional shares truncate to zero.
4. The last line receives `0.02` despite only `0.01` headroom.

## Suggested direction

Use a deterministic largest-remainder allocator in integer minor units with per-line caps, redistributing residual cents only to lines that retain headroom.

## Tests required

- Cent-scale partial allocations never exceed any line.
- Item sums still equal each parent leg exactly.
- Multi-leg and tax splits preserve both constraints.

## Dependencies / Related findings

- `BUG-005-invalid-lines-are-silently-reallocated.md`
- `BUG-001-mixed-tender-refunds-can-overcompensate-customers.md`

## Recommendation

Replace uncapped last-line absorption with bounded minor-unit allocation.

## Acceptance criteria

- Every RefundItem gross is at most its locked line headroom.
- Every leg's item gross sum equals the Refund amount exactly.
- Results are deterministic across retries and payment legs.

## Resolution (2026-08-14)

Replaced uncapped last-line absorption in
`RefundService::splitAllocationAcrossLines()` with a largest-remainder
allocator over integer cents: each line's floor share is capped at its own
balance, and the leg's residual cents are distributed one at a time —
largest fractional remainder first, deterministic tie-break by index — only
to lines with remaining capacity. See
[Modules/Refund/App/Services/RefundService.php](../../../Modules/Refund/App/Services/RefundService.php)
and
[RefundAllocationTest::test_cent_scale_rounding_never_exceeds_a_line_balance](../../../Modules/Refund/Tests/Feature/RefundAllocationTest.php).
