# [BUG] Manual capture transitions race

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:291-337`
- `Modules/Payment/App/Services/PaymentService.php:340-388`
- `Modules/Payment/App/Repositories/PaymentRepository.php:39-42`

**Related code:**
- `Modules/Payment/App/Http/Controllers/Tenant/PaymentController.php:83-120`
- `Modules/Payment/tests/Feature/ManualCaptureTest.php:154-167`

**Related documentation:**
- `documentation/workflows/payment-flow.md:114-139`

**Related specs:**
- `specs/051-payment/spec.md:145-167`

## Description

Approve/reject use transactions but load the Payment without `lockForUpdate`. Concurrent approvals can both observe an approvable state and dispatch success twice; approve racing reject can leave Payment and Order states determined by last writer with contradictory events/metadata.

## Evidence

Both methods call the global finder, check the in-memory status, then update. The repository finder is a plain `firstOrFail()`. The idempotency test covers only an already-paid row before the call.

## Expected behavior

One actor wins a serialized legal transition, and subsequent/racing actions become audited no-ops or conflicts.

## Actual behavior

Multiple workers can authorize from the same stale state and emit mutually incompatible effects.

## Why it matters

Manual money confirmation can duplicate fulfilment or approve a transfer another admin simultaneously rejected.

## Root cause

The transition transaction does not lock the row or use a conditional status update.

## Reproduction / Failure scenario

1. Two admins approve the same pending payment concurrently.
2. Both read `pending_approval`.
3. Both write paid and dispatch `PaymentSucceeded`.

## Suggested direction

Lock the Payment row, validate provider-specific current state inside the lock, use one state-machine transition, and dispatch after commit.

## Tests required

- Concurrent approvals emit one success.
- Approval racing rejection yields one deterministic state/event.
- Cross-tenant pre-scope remains 404.

## Affected modules

- Order, Inventory, Wallet, GiftCard, and Commission.

## Dependencies / Related findings

- `BUG-007-bank-transfer-can-be-approved-without-proof.md`

## Recommendation

Fix before production — capture authority must be serialized.

## Acceptance criteria

- Manual transitions lock or conditionally update the current state.
- Exactly one terminal event is emitted for a contested transition.

## Resolution (2026-08-14)

Both `approveManualCapture()` and `rejectManualCapture()` now load the Payment with `findByIdGlobalForUpdate()` (`lockForUpdate`) inside their existing `DB::transaction()`, so a concurrent approve/reject serializes on the row instead of both reading the same stale status. `PaymentSucceeded`/`ManualCaptureRejected` dispatch moved to `DB::afterCommit()`.
