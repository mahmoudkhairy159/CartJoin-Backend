# [DATA] Refunds do not identify their source decision

**Module:** Refund
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Models/Refund.php:30-46`
- `Modules/Refund/Database/migrations/2026_06_20_220000_create_refunds_table.php:11-30`

**Related code:**
- `Modules/OrderReturn/App/Services/ReturnService.php:521-565`
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:182-194`

**Related documentation:**
- `documentation/business-requirements/finance-admin.md:45-52`
- `documentation/business-requirements/support-agent.md:23-39`

**Related specs:**
- `specs/052-refund/spec.md:318-329`
- `specs/053-order-return/spec.md`

## Description

Refund persists order/payment and free-text reason, but no Return, approval/request, automation source, or allocation-group identity.

## Evidence

OrderReturn calls `initiate()` without a source ID, and Refund has no source columns. Commission classifies a return reversal by searching free-text reason for “return,” explicitly acknowledging that a dedicated marker would be more robust.

## Expected behavior

Every Refund should link immutably to the decision/workflow that authorized it and to sibling legs created by the same command.

## Actual behavior

Finance/support cannot traverse from a refund to its Return or approval. Reporting guesses source type from human text, and duplicate-command identity is unavailable.

## Why it matters

Disputes, commission classifications, audit review, idempotency, and return/refund reconciliation become heuristic instead of evidentiary.

## Root cause

The original schema modeled only payment execution legs and never added a parent command/source association when OrderReturn and approval requirements arrived.

## Reproduction / Failure scenario

1. Issue a Refund from an inspected OrderReturn whose reason is “damaged.”
2. Inspect the Refund: it contains no return_request_id/source link.
3. Commission searches the reason for “return,” fails, and classifies the adjustment as a generic refund.
4. Support cannot prove which return authorized the money movement.

## Suggested direction

Add an immutable refund command/allocation group with typed source (`return`, direct approval, cancellation, system), source ID/event key, decision actor, and idempotency key; link every payment leg to it.

## Tests required

- OrderReturn-issued refunds resolve back to their source.
- Multi-payment legs share one command identity.
- Commission/reporting use typed source, not reason text.
- Source key enforces replay idempotency.

## Affected modules

- OrderReturn, Commission, SettlementPayout, SupportTicket, AuditLog, and Reports.

## Dependencies / Related findings

- `BUG-004-refund-initiation-is-not-idempotent.md`
- `GAP-001-refunds-bypass-required-approval-controls.md`

## Recommendation

Introduce source identity before expanding automated refund producers.

## Acceptance criteria

- Every Refund leg belongs to one auditable source decision/allocation group.
- Source classification never depends on free text.
- Finance/support can navigate the complete authorization chain.

## Resolution (2026-08-14)

Added `refund_commands` (typed `source_type`/`source_id`, optional
`idempotency_key` — shared with `BUG-004`) and `refunds.refund_command_id`.
`OrderReturn::issueRefund()` now passes `source_type: 'return'`,
`source_id: $return->id`. `Commission\App\Actions\ReverseCommissionAction::isReturnRefund()`
reads `refund.command.source_type === 'return'` first, falling back to the
historical reason-text heuristic only for rows with no command/source_type
(pre-existing data). See
[Modules/Refund/App/Models/RefundCommand.php](../../../Modules/Refund/App/Models/RefundCommand.php),
[Modules/OrderReturn/App/Services/ReturnService.php](../../../Modules/OrderReturn/App/Services/ReturnService.php),
and
[Modules/Commission/App/Actions/ReverseCommissionAction.php](../../../Modules/Commission/App/Actions/ReverseCommissionAction.php).
