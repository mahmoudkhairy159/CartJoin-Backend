# [BUG] Capture failures are logged and permanently acknowledged

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Listeners/OnOrderConfirmedListener.php:64-85`
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:86-95`

**Related specs:**
- `specs/057-commission/spec.md:168-174`

## Description

The queued listener catches every per-item exception, logs it, and completes successfully. The action separately catches all resolver failures and returns `null`.

## Evidence

Queue retry policy never activates for captured exceptions. Configuration ambiguity, missing settings, database failures, and integration defects can leave an order item without commission indefinitely.

## Expected behavior

Transient failures retry; permanent business/configuration failures create a visible recovery case or fail the job with actionable context.

## Actual behavior

The job acknowledges the event and reports capture complete even when one or every item failed.

## Why it matters

The marketplace silently loses commission revenue and finance teams have no authoritative list or replay command for missing rows.

## Root cause

Sibling isolation was implemented by swallowing errors rather than collecting failures and preserving queue/recovery semantics.

## Reproduction / Failure scenario

Create ambiguous active rules, confirm an order, and let the listener run. Resolution throws, the action returns null, the job succeeds, and no commission or recovery record is created.

## Suggested direction

Classify transient versus permanent failures, rethrow retryable errors, persist item-level recovery state, and provide an idempotent replay workflow.

## Tests required

- Database/transient errors cause queue retry.
- Permanent configuration failure creates an operator-visible case.
- Replay captures missing rows without duplicates.

## Affected modules

- Order, Payment, Settings, and Reports.

## Dependencies / Related findings

- `BUG-007-rule-activation-and-concurrent-inserts-can-create-ambiguity.md`

## Recommendation

Add revenue-recognition failure handling before production settlement.

## Acceptance criteria

- A failed item is never represented as successful completion only.
- Every missing commission has a retry or recovery path with tenant/order/item identity.
