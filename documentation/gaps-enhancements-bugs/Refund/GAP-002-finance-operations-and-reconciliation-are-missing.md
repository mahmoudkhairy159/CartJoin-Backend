# [GAP] Finance operations and reconciliation are missing

**Module:** Refund
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a new finance-operations surface/subsystem)
**Confidence:** high

**Location(s):** `Modules/Refund/routes/admin-api.php:12-18`, `Modules/Refund/routes/tenant-api.php:17-37`, `Modules/Refund/App/Contracts/RefundServiceInterface.php:17-62`
**Related code:** `Modules/Refund/App/Services/RefundService.php:618-725`
**Related documentation:** `documentation/business-requirements/finance-admin.md:29-38`, `documentation/business-requirements/finance-admin.md:63-69`, `documentation/business-requirements/finance-admin.md:105-125`, `documentation/business-requirements/platform-admin.md:108-129`, `documentation/modules/refund.md:220-246`
**Related specs:** `specs/052-refund/spec.md:300-327`

## Description

The Refund module exposes list and detail views plus tenant initiation and manual settlement, but it has no finance-oriented operational surface for investigating or recovering refunds. There is no stuck-refund queue, history/event inspection endpoint, provider reconciliation, retry operation, controlled override, or export.

## Evidence

- Admin routes are read-only and expose only index and show operations.
- Tenant routes expose preview, creation, and settlement but no retry, reconcile, cancel, override, history, event, or export operation.
- The service contract contains no operational recovery or reconciliation methods.
- Online initiation can leave a refund pending when provider dispatch cannot complete, yet the module supplies no supported recovery workflow.
- Finance and platform-admin requirements explicitly call for monitoring, reconciliation, exception handling, audit review, and reporting capabilities.

## Expected behavior

Authorized finance operators should be able to identify pending or inconsistent refunds, inspect immutable lifecycle evidence, reconcile provider state, perform controlled recovery actions, and export auditable results.

## Actual behavior

Operators can view refund summaries but cannot resolve exceptions through a supported Refund API or service operation.

## Why it matters

Refunds are financial liabilities. Without operational tooling, transient provider failures and ledger mismatches require direct database intervention or remain unresolved, weakening auditability and customer support.

## Root cause

The implemented surface covers the basic request lifecycle but omits the finance-operations capabilities described by the product requirements and feature specification.

## Reproduction / Failure scenario

1. An online refund remains pending after gateway dispatch fails or times out.
2. A finance operator lists the refund and confirms it is stale.
3. No supported endpoint exists to view attempts, reconcile the provider, retry safely, cancel, override with approval, or export the exception.

## Suggested direction

Add a finance operations layer with filtered exception queues, history/event detail, idempotent retry and provider reconciliation commands, controlled overrides with maker-checker authorization, and queued exports. Preserve immutable audit records for every action.

## Tests required

- Feature tests for finance-only authorization on operational endpoints.
- Reconciliation tests for provider success, failure, timeout, and conflicting state.
- Idempotency tests for retry and override commands.
- Audit-history tests for every operator action.
- Export job tests using the designated exports queue.

## Dependencies / Related findings

- `BUG-006-pending-refunds-have-no-recovery-path.md`
- `GAP-001-refunds-bypass-required-approval-controls.md`
- `BUG-003-webhooks-can-settle-the-wrong-refund.md`

## Recommendation

Treat reconciliation and exception handling as required finance controls, not optional administrative convenience.

## Acceptance criteria

- Authorized finance users can list and filter stale, failed, mismatched, and manually pending refunds.
- Refund history, provider references, attempts, and lifecycle events are inspectable without direct database access.
- Provider reconciliation and retry operations are idempotent and concurrency-safe.
- Overrides require explicit permission, reason, and maker-checker approval where configured.
- Every action records actor, timestamp, previous state, new state, and rationale.
- Large exports run asynchronously on the exports queue.
