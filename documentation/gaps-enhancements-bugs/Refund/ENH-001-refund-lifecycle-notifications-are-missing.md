# [ENH] Refund lifecycle notifications are missing

**Module:** Refund
**Category:** enh
**Severity:** medium
**Priority:** P2
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires new domain events + notification listeners, not a contained refactor)
**Confidence:** high

**Location(s):** `Modules/Refund/App/Providers/EventServiceProvider.php:14-21`, `Modules/Refund/App/Events/RefundSucceeded.php:11-22`
**Related code:** `Modules/Refund/App/Services/RefundService.php:565-615`, `Modules/Refund/App/Services/RefundService.php:728-803`, `Modules/Refund/App/Services/RefundService.php:847-873`
**Related documentation:** `documentation/business-requirements/customer.md:123-131`, `documentation/business-requirements/tenant-admin.md:116-123`, `documentation/business-requirements/vendor-admin.md:130-139`, `documentation/workflows/payment-flow.md:181-184`, `documentation/modules/refund.md:210-220`
**Related specs:** `specs/052-refund/spec.md:145-152`

## Description

Refund lifecycle changes are not communicated to the affected customer or operational actors. The module defines only a success integration event and registers no Refund-owned notification listeners for requested, manual-action-required, succeeded, or failed states.

## Evidence

- The Refund event provider contains no listener mappings.
- `RefundSucceeded` is the only Refund lifecycle event class.
- Initiation, transition to manual pending, and failure do not dispatch corresponding domain events.
- The success event is consumed by accounting/integration modules, but there is no customer-, tenant-, or vendor-facing notification workflow in Refund.
- Actor requirements and the payment workflow require refund status communication.

## Expected behavior

Relevant actors should receive localized, channel-appropriate notifications when a refund is requested, requires manual handling, succeeds, or fails, with safe references and next actions.

## Actual behavior

Refund state changes are visible only when callers poll the API or inspect the database.

## Why it matters

Customers lack confidence about money movement, support teams receive avoidable inquiries, and finance operators can miss manual or failed refunds.

## Root cause

The implementation focused on ledger transitions and downstream accounting integrations without modeling the complete lifecycle as notification-capable domain events.

## Reproduction / Failure scenario

1. A tenant initiates a refund that becomes manual pending.
2. The customer, tenant finance team, and relevant vendor receive no notification.
3. The refund later succeeds or fails and the actors still receive no lifecycle update.

## Suggested direction

Define after-commit lifecycle events and queued notification listeners for requested, manual-pending, succeeded, and failed transitions. Apply actor-specific redaction, localization, channel preferences, and deduplication.

## Tests required

- Event-dispatch tests for each valid state transition.
- Tests proving events are emitted only after transaction commit.
- Notification recipient and tenant/vendor-scope tests.
- Localization, redaction, preference, and duplicate-suppression tests.
- Tests confirming retries do not send duplicate success notifications.

## Dependencies / Related findings

- `GAP-002-finance-operations-and-reconciliation-are-missing.md`
- `API-002-refund-responses-hide-destination-and-audit-actors.md`

## Recommendation

Model customer and operator communication as part of the refund lifecycle contract and deliver it asynchronously after committed state changes.

## Acceptance criteria

- Refund requested, manual-pending, succeeded, and failed transitions publish after-commit events.
- Customers receive localized status notifications without sensitive provider data.
- Authorized tenant and vendor operators receive scoped actionable notifications.
- Notification delivery is queued, retryable, preference-aware, and idempotent.
- Notification failures cannot roll back or change the committed refund state.
