# [ENH] Wallet events and notifications are inert

**Module:** Wallet
**Category:** enh
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Notifications/WalletAdjustmentPostedNotification.php:1-41`
- `Modules/Wallet/App/Events/WalletReconciliationMismatchDetected.php:1-26`

**Related code:**
- `Modules/Wallet/App/Services/WalletReconciliationService.php:204-248`
- `Modules/Wallet/App/Providers/EventServiceProvider.php:23-32`

**Related documentation:**
- `documentation/modules/wallet.md:280-292`

**Related specs:**
- `specs/061-wallet/spec.md:328-334`

## Description

The module defines an adjustment notification and reconciliation-mismatch event but never sends or dispatches them. No listener provides customer balance/refund/adjustment notifications or finance mismatch alerts.

## Evidence

A bounded Wallet search finds only the class declarations for `WalletAdjustmentPostedNotification` and `WalletReconciliationMismatchDetected`. Reconciliation upsert returns cases without dispatching the event, and event-provider mappings cover only incoming cross-module events.

## Expected behavior

Customers and operators should receive after-commit notifications for relevant Wallet lifecycle changes, while reconciliation mismatches should trigger operational ownership without governing ledger success.

## Actual behavior

Defined notification/event artifacts are dead code and the module document's published-event/transaction-notification claim is not realized.

## Why it matters

Customers may miss balance-impacting actions and finance teams may not learn about drift until manually inspecting cases.

## Root cause

Domain artifacts were scaffolded without completing dispatch points, recipients, listener wiring, and delivery tests.

## Reproduction / Failure scenario

1. Approve and post a manual Wallet adjustment.
2. Seed and reconcile a balance mismatch.
3. Observe persisted state/case.
4. No notification or mismatch event is emitted.

## Suggested direction

Define notification policy by event/actor, dispatch after commit, add finance alert consumers, and keep delivery failure isolated from financial transactions.

## Tests required

- Posted adjustments notify the intended customer/finance actors after commit.
- Mismatch create/reopen dispatches one deduplicated operational event.
- Rollback sends nothing.
- Notification failure cannot roll back Wallet value.

## Affected modules

- Notification, User, TenantAdmin, and Reports.

## Dependencies / Related findings

- `AUDIT-001-privileged-reads-exports-and-denials-are-not-audited.md`

## Recommendation

Complete or remove the inert artifacts so operational behavior matches the documented contract.

## Acceptance criteria

- Required Wallet lifecycle and mismatch events dispatch after commit.
- Recipients, channels, redaction, and deduplication are explicit.
- Delivery failures are retried independently of ledger success.
