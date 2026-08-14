# [BUG] Invalid lines are silently reallocated

**Module:** Refund
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Services/RefundService.php:64-138`
- `Modules/Refund/App/Services/RefundService.php:526-594`

**Related code:**
- `Modules/Refund/App/Http/Requests/Tenant/Refund/StoreRefundRequest.php:15-24`
- `Modules/Refund/App/Http/Requests/Tenant/Refund/PreviewRefundRequest.php:11-18`

**Related documentation:**
- `documentation/business-rules.md:111-119`
- `documentation/business-requirements/tenant-admin.md:59-65`

**Related specs:**
- `specs/052-refund/spec.md:92-104`
- `specs/052-refund/spec.md:173-198`

## Description

Order-item IDs missing from the scoped order are silently discarded rather than rejecting the request. The requested amount is then redistributed across whatever valid lines remain.

## Evidence

FormRequests validate only integer/distinct shape, not scoped existence. `refundableBalanceForLines()` queries matching order+tenant items and uses `continue` when an ID is absent. Neither preview nor initiate compares requested IDs with resolved IDs.

## Expected behavior

Every requested line should resolve to the scoped order, or the whole command should fail with a tenant-safe 422/404-style error before allocation.

## Actual behavior

A mixed valid/invalid request can succeed and put its full amount on the valid line, changing the approved product/vendor/tax distribution.

## Why it matters

Commission clawback, tender restoration, vendor visibility, tax credit notes, and return quantities follow RefundItem allocations. Silently changing those allocations is financial and audit corruption.

## Root cause

Tenant-safe query filtering was treated as sufficient validation; cardinality and identity reconciliation were omitted.

## Reproduction / Failure scenario

1. Submit two lines: one valid item with `100.00` balance and one foreign/missing item.
2. Request `100.00` total.
3. The invalid line is dropped.
4. The entire `100.00` is allocated to the valid line instead of rejecting the command.

## Suggested direction

Resolve and lock all requested IDs, compare exact sets, and return a generic invalid-line error that does not reveal foreign-tenant existence. Apply the same rule to preview and initiate.

## Tests required

- Mixed valid/foreign and valid/missing IDs cause no writes or dispatch.
- Cross-tenant IDs never reveal existence.
- Preview and execution reject the identical malformed set.

## Dependencies / Related findings

- `AUTH-001-vendor-scope-depends-on-mutable-products.md`
- `BUG-008-rounding-can-exceed-a-line-balance.md`

## Recommendation

Fail closed on any unresolved requested line.

## Acceptance criteria

- Requested and resolved order-item identity sets must match exactly.
- No amount is redistributed after a line-resolution failure.
- Failure responses preserve tenant non-enumeration.

## Resolution (2026-08-14)

`RefundService::refundableBalanceForLines()` now compares every requested
`order_item_id` against the tenant-scoped resolved set before computing any
balance; an unresolved ID throws the new generic
`InvalidRefundLineException` (422, `{"errors":{"lines":[...]}}`), rejecting
the whole command with no writes. Applies identically to `preview()` and
`initiate()` since both share this method. See
[Modules/Refund/App/Services/RefundService.php](../../../Modules/Refund/App/Services/RefundService.php),
[Modules/Refund/App/Exceptions/InvalidRefundLineException.php](../../../Modules/Refund/App/Exceptions/InvalidRefundLineException.php),
and
[RefundAllocationTest::test_invalid_line_rejects_the_whole_command](../../../Modules/Refund/Tests/Feature/RefundAllocationTest.php).
