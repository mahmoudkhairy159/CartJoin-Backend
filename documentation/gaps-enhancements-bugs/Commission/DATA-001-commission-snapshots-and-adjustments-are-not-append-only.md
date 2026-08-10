# [DATA] Commission snapshots and adjustments are not append-only

**Module:** Commission
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Models/OrderItemCommission.php:37-65`
- `Modules/Commission/App/Models/OrderItemCommission.php:76-98`

**Related code:**
- `Modules/Commission/App/Models/CommissionAdjustment.php:25-59`
- `Modules/Commission/App/Queries/CommissionSettlementQuery.php:65-75`

**Related specs:**
- `specs/057-commission/spec.md:255-256`
- `specs/057-commission/data-model.md:187-198`

## Description

Commission snapshots remain fillable, updateable, and deletable until settlement. Adjustments have no update/delete guard at any point. Query-builder writes bypass the settled-row model hook entirely.

## Evidence

The only model invariant checks non-settlement dirty fields when the original status is already `SETTLED`; neither model blocks deletion, and the adjustment model declares every ledger field fillable.

## Expected behavior

Captured financial snapshots and signed adjustment rows are write-once; corrections are new compensating entries. Only explicit lifecycle columns change under controlled services.

## Actual behavior

Internal code, maintenance commands, or future endpoints can rewrite/delete evidence without triggering a compensating ledger trail.

## Why it matters

Settlement recomputation and dispute evidence depend on history that the application does not actually preserve.

## Root cause

Immutability was scoped to one post-settlement Eloquent update event rather than the full financial record lifecycle and write mechanisms.

## Suggested direction

Restrict fillable fields, reject update/delete for ledger evidence, isolate lifecycle transitions, and add database/privilege protections or immutable audit detection appropriate to the deployment.

## Tests required

- Pre- and post-settlement money mutations fail.
- Adjustment update/delete fails.
- Allowed status transition succeeds through the domain service only.
- Raw/bulk mutation is detected or prohibited by the chosen strategy.

## Affected modules

- SettlementPayout, Refund, Reports, and AuditLog.

## Dependencies / Related findings

- `DATA-002-financial-events-dispatch-before-transaction-commit.md`

## Recommendation

Enforce append-only evidence before treating statements as auditable.

## Acceptance criteria

- Financial amount, scope, source, and snapshot fields cannot be changed or deleted after creation.
- Every correction is a linked compensating adjustment.
