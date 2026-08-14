# [BUG] Pending refunds have no recovery path

**Module:** Refund
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a queue-backed reconciliation subsystem, tracked with GAP-002)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Services/RefundService.php:618-725`

**Related code:**
- `Modules/Refund/App/Repositories/RefundRepository.php:153-183`
- `Modules/Refund/Tests/Feature/RefundDispatchFailureTest.php:24-72`

**Related documentation:**
- `documentation/modules/refund.md:220-246`
- `documentation/ecommerce-roadmap.md:163-169`
- `documentation/business-requirements/finance-admin.md:63-69`

**Related specs:**
- `specs/052-refund/spec.md:300-327`

## Description

Committed PENDING rows are stranded when a driver/gateway is unavailable, dispatch throws, or the success webhook never arrives. The module records logs/events but provides no retry, polling, expiry, manual-review case, or operator action.

## Evidence

`process()` returns the unchanged Refund for missing drivers/gateways and catches dispatch exceptions while keeping PENDING. Those rows reserve headroom. The module has no Jobs directory or recovery route; its documentation explicitly lists the sweeper as deferred. Tests assert only that the row and critical log exist.

## Expected behavior

Online pending refunds should have bounded retry/reconciliation: poll provider truth, retry idempotently where safe, and escalate after a defined threshold without releasing money incorrectly.

## Actual behavior

PENDING can be permanent, indefinitely blocking later legitimate refunds and leaving customer/provider truth unresolved.

## Why it matters

Provider outages, gateway deactivation, dropped acknowledgements, and lost callbacks are ordinary production conditions. A log line is not an operable recovery mechanism.

## Root cause

The initial spec deferred reconciliation, but the module was moved to implemented/live status without the required operational follow-up.

## Reproduction / Failure scenario

1. Initiate an online refund.
2. Remove/deactivate the gateway, throw after provider acceptance, or drop the callback.
3. Refund remains PENDING and its amount continues reserving headroom.
4. No scheduled or manual Refund workflow can resolve it.

## Suggested direction

Add a queue-backed reconciliation state/case with attempt counters, backoff, provider lookup, exact correlation, alerting, and safe finance-admin resolution. Keep MANUAL_PENDING out of automated stuck detection.

## Tests required

- Missing driver/gateway opens actionable recovery without losing the row.
- Lost callback is reconciled from provider truth exactly once.
- Exhausted retries notify/flag finance and do not auto-release headroom.

## Dependencies / Related findings

- `BUG-002-downstream-failures-can-roll-back-confirmed-refunds.md`
- `BUG-003-webhooks-can-settle-the-wrong-refund.md`
- `GAP-002-finance-operations-and-reconciliation-are-missing.md`

## Recommendation

Treat stuck-refund recovery as required production functionality, not an optional scheduler.

## Acceptance criteria

- Every online PENDING row has a visible recovery state and next action.
- Provider reconciliation uses exact attribution and idempotent effects.
- Finance can resolve terminal exceptions without direct database edits.
