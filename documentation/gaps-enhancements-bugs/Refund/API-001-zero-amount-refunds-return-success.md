# [API] Zero-amount refunds return success

**Module:** Refund
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Http/Requests/Tenant/Refund/StoreRefundRequest.php:15-24`
- `Modules/Refund/App/Http/Requests/Tenant/Refund/PreviewRefundRequest.php:11-18`

**Related code:**
- `Modules/Refund/App/Services/RefundService.php:360-423`
- `Modules/Refund/App/Services/RefundService.php:565-615`
- `Modules/Refund/App/Http/Controllers/Tenant/RefundController.php:99-125`

**Related documentation:**
- `documentation/business-rules.md:111-119`
- `documentation/workflows/payment-flow.md:161-183`

**Related specs:**
- `specs/052-refund/spec.md:92-104`

## Description

The API accepts `amount: "0"`/`"0.00"`, creates no refund legs, and returns a successful 201 response with an empty collection.

## Evidence

The regex permits zero and has no positive-value rule. Amount validation rejects only values above available headroom. `planAllocation()` creates no legs for a non-positive remaining amount, and `initiate()` returns an empty list that the controller treats as created.

## Expected behavior

Refund amount must be a positive monetary value, and successful creation must produce at least one persisted allocation leg.

## Actual behavior

A no-op command is represented as successful financial creation.

## Why it matters

Clients, audit logs, automation, and operators cannot distinguish a valid issued refund from an accepted command that did nothing.

## Root cause

Validation enforces decimal shape but not financial semantics, and the service has no non-empty-plan postcondition.

## Reproduction / Failure scenario

1. POST a valid order/line set with `amount: "0.00"`.
2. Validation passes.
3. Allocation returns no legs.
4. Endpoint responds 201 while no Refund exists.

## Suggested direction

Validate a normalized positive amount and assert allocation produces at least one positive leg before returning success.

## Tests required

- Zero formats fail with the standard 422 envelope.
- Tiny positive `0.01` succeeds only with sufficient line/payment headroom.
- A successful store response always contains persisted Refund IDs.

## Dependencies / Related findings

- `BUG-008-rounding-can-exceed-a-line-balance.md`

## Recommendation

Reject zero before service allocation.

## Acceptance criteria

- Amount is strictly greater than zero at scale two.
- Empty allocation plans cannot return 201.
- Preview and store share the same validation semantics.

## Resolution (2026-08-14)

`StoreRefundRequest`/`PreviewRefundRequest`'s `amount` regex now rejects
`0`/`0.0`/`0.00` (negative lookahead) while still accepting `0.01` and up.
`RefundService::initiate()` additionally rejects a non-positive amount
before allocation (defense in depth for direct service callers such as
`OrderReturn`) and asserts the allocated plan is non-empty before returning,
throwing `RefundAmountExceededException` otherwise. See
[Modules/Refund/App/Http/Requests/Tenant/Refund/StoreRefundRequest.php](../../../Modules/Refund/App/Http/Requests/Tenant/Refund/StoreRefundRequest.php)
and
[RefundAllocationTest::test_zero_amount_refund_is_rejected](../../../Modules/Refund/Tests/Feature/RefundAllocationTest.php).
