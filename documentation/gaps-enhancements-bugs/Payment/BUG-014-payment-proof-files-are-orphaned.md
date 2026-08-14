# [BUG] Payment proof files are orphaned

**Module:** Payment
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:269-288`
- `Modules/Payment/App/Services/PaymentService.php:358-373`

**Related code:**
- `Modules/Payment/config/config.php:6-19`
- `Modules/Payment/App/Models/Payment.php:57-63`

**Related documentation:**
- `documentation/workflows/payment-flow.md:119-134`

**Related specs:**
- `specs/051-payment/spec.md:145-167`

## Description

Proof upload writes the file before the database update without cleanup on failure. Rejection clears `proof_path` without deleting the private object. Re-upload/replacement has no old-file lifecycle either.

## Evidence

`store()` returns a path, then repository update runs. Reject writes null only. No Payment observer/job/storage delete path exists.

## Expected behavior

Each Payment owns at most the current proof; rejected/replaced/failed uploads are deleted deterministically with auditable retention rules.

## Actual behavior

Private financial documents accumulate after rejection, replacement, or DB failure and become unreachable.

## Why it matters

The platform retains personal financial evidence beyond its active workflow, increasing storage cost and privacy/retention exposure.

## Root cause

Database state and object storage are updated independently without compensation or cleanup.

## Reproduction / Failure scenario

1. Upload proof and reject the payment.
2. DB path becomes null.
3. The original private object remains on disk with no lookup/cleanup route.

## Suggested direction

Delete/retain files through an explicit lifecycle with after-commit cleanup and compensation for failed DB writes; define retention policy for audit evidence.

## Tests required

- Rejected/replaced proof follows the documented retention/delete policy.
- DB failure removes a newly uploaded orphan.
- Cleanup never deletes another payment's object.

## Dependencies / Related findings

- `GAP-001-approvers-cannot-view-bank-transfer-proof.md`

## Recommendation

Schedule for next release — private financial files need a complete lifecycle.

## Acceptance criteria

- No unreachable proof object remains after failure/replacement/rejection beyond policy.
- Cleanup is scoped, audited, and tested.

## Resolution (2026-08-14)

`uploadProof()` now deletes the newly-stored object if the subsequent DB update throws, and deletes any *previous* proof file once a replacement upload's DB write succeeds. `rejectManualCapture()` now deletes the rejected proof object (via `DB::afterCommit`) after clearing `proof_path`, instead of leaving the object on disk. Not addressed: no automated test was added for these paths — tracked under `TEST-001`.
