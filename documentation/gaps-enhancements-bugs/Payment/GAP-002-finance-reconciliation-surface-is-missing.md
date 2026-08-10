# [GAP] Finance reconciliation surface is missing

**Module:** Payment
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Payment/routes/admin-api.php:16-20`
- `Modules/Payment/routes/tenant-api.php:18-38`
- `Modules/Payment/config/acl.php:7-14`

**Related code:**
- `Modules/Payment/App/Models/PaymentEvent.php:14-49`
- `Modules/Payment/App/Jobs/RetryFailedPaymentWebhooksJob.php:51-80`

**Related documentation:**
- `documentation/business-requirements/finance-admin.md:29-38`
- `documentation/business-requirements/finance-admin.md:63-69`
- `documentation/business-requirements/finance-admin.md:105-117`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Finance requirements call for payment reconciliation, export, and investigation of missing/duplicate webhooks. Payment exposes only transaction list/show plus tenant capture actions. PaymentEvent has no inspection surface, there is no reconciliation incident/override/retry workflow, and `payments.export`/gateway-management admin ACL keys have no routes.

## Evidence

Admin routes contain two GETs; tenant routes contain gateway CRUD/payment read/manual capture. Event/sweeper state is accessible only through database/logs.

## Expected behavior

Authorized platform/tenant finance can inspect event history, identify mismatches, export scoped evidence, and trigger audited safe recovery/escalation.

## Actual behavior

Finance cannot perform the documented operational workflow through supported APIs.

## Why it matters

Captured-but-pending, duplicate, poisoned, or failed webhook states require direct database intervention.

## Root cause

Spec 051 delivered transaction processing but not its operational reconciliation plane.

## Reproduction / Failure scenario

1. A webhook job exhausts retries.
2. Finance opens available Payment APIs.
3. No event details, failure history, export, or safe retry action exists.

## Suggested direction

Design an explicit permissioned reconciliation/event surface with redaction, immutable audit actions, export jobs, and safe idempotent retry/escalation.

## Tests required

- Platform/tenant finance scope and permissions are enforced.
- Raw secrets/sensitive payload fields are redacted.
- Retry is idempotent, tenant-aware, and audited.
- Export is queued and retained securely.

## Affected modules

- Reports, AuditLog, Notification, and platform operations.

## Dependencies / Related findings

- `BUG-013-webhook-sweeper-cannot-recover-intent-only-events.md`
- `SEC-001-unsigned-orphans-can-poison-webhook-idempotency.md`

## Recommendation

Schedule for next release — production finance needs a supported reconciliation path.

## Acceptance criteria

- Authorized finance actors can inspect and resolve documented payment exceptions.
- Every action is tenant-scoped, permissioned, idempotent, redacted, and audited.
