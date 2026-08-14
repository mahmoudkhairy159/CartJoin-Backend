# [BUG] Bank transfer can be approved without proof

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:291-319`
- `Modules/Payment/App/Gateways/BankTransferGateway.php:23-30`

**Related code:**
- `Modules/Payment/App/Services/PaymentService.php:269-288`
- `Modules/Payment/App/Http/Controllers/Tenant/PaymentController.php:83-99`

**Related documentation:**
- `documentation/workflows/payment-flow.md:119-139`
- `documentation/business-rules.md:98-105`

**Related specs:**
- `specs/051-payment/spec.md:145-167`

## Description

BankTransferGateway declares that proof is required, but approval accepts `AWAITING_CONFIRMATION` as well as `PENDING_APPROVAL` for every manual provider. The service never consults `requiresProof` or verifies a proof path.

## Evidence

Bank transfer starts awaiting confirmation and moves to pending approval only on proof upload. The approval status allowlist nevertheless includes both states and writes paid immediately.

## Expected behavior

COD may approve from awaiting confirmation; bank transfer may approve only from pending approval with retained evidence.

## Actual behavior

An authorized tenant admin can mark a bank transfer paid before any customer proof exists.

## Why it matters

The audit substitute for external provider authority becomes an unsupported manual assertion, enabling false revenue and fulfilment.

## Root cause

The code branches on manual/online kind but ignores provider capability requirements during capture.

## Reproduction / Failure scenario

1. Create a bank-transfer payment in awaiting confirmation.
2. Call the tenant approve endpoint without uploading proof.
3. Payment and Order payment status become paid.

## Suggested direction

Use driver capabilities in the locked transition: proof-requiring gateways must have `PENDING_APPROVAL` and a valid private object before approval.

## Tests required

- Bank transfer without proof cannot be approved.
- Bank transfer with valid proof can be approved.
- COD remains approvable without proof.

## Dependencies / Related findings

- `GAP-001-approvers-cannot-view-bank-transfer-proof.md`
- `BUG-006-manual-capture-transitions-race.md`

## Recommendation

Fix before production — the required evidence gate is bypassable.

## Acceptance criteria

- Bank-transfer approval requires pending-approval state and existing proof.
- COD retains its separate cash-collected path.

## Resolution (2026-08-14)

`approveManualCapture()` now consults `$driver->capabilities()->requiresProof`: a proof-requiring gateway (bank transfer) must be in `PENDING_APPROVAL` with a non-empty `proof_path`, or the approval is rejected with `InvalidArgumentException`. COD (`requiresProof = false`) is unaffected and keeps approving from `AWAITING_CONFIRMATION`.
