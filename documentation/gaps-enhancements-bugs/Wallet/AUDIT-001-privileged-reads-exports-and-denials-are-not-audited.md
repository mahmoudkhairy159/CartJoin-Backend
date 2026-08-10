# [AUDIT] Privileged reads, exports, and denials are not audited

**Module:** Wallet
**Category:** audit
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletAuditService.php:18-70`
- `Modules/Wallet/App/Services/WalletReportingService.php:43-233`

**Related code:**
- `Modules/Wallet/App/Http/Controllers/Tenant/WalletReportingController.php:27-90`
- `Modules/Wallet/App/Services/WalletAdjustmentService.php:89-99`

**Related documentation:**
- `documentation/modules/wallet.md:264-278`

**Related specs:**
- `specs/061-wallet/spec.md:328-334`

## Description

Wallet records selected successful ledger, adjustment, lifecycle, and case-resolution writes, but privileged reads, liability views, export lifecycle actions, and denied paths lack durable audit evidence.

## Evidence

Reporting methods for account/case/liability reads and export create/show/download do not call `WalletAuditService`. Existing call sites do not supply `actor_guard`, and validation/authorization/domain denials are not recorded. Spec 061 explicitly includes privileged reads, exports, and denied value paths.

## Expected behavior

Every successful or denied privileged Wallet path should be attributable to tenant, guard, actor/system, target, reason, correlation, and outcome.

## Actual behavior

Sensitive finance reads and export access can occur without a Wallet audit row, while existing events often omit guard identity.

## Why it matters

Incident response and compliance cannot prove who viewed/exported liability data or why a privileged request was denied.

## Root cause

Audit calls are embedded in selected domain success paths instead of enforced consistently at the privileged command/query boundary.

## Reproduction / Failure scenario

1. A tenant finance actor views liability and reconciliation cases.
2. The actor requests and later accesses an export.
3. Query `wallet_audit_events` for those actions.
4. No corresponding events exist.

## Suggested direction

Define an auditable action catalog and wrap every privileged command/query, including denied outcomes, with actor guard and request correlation. Write after authorization but without leaking sensitive payloads.

## Tests required

- Privileged read/export success writes one attributed event.
- Authorization, state, and validation denials write redacted outcomes where policy permits.
- Actor guard and correlation ID are populated.
- Retries do not create misleading duplicate success evidence.

## Affected modules

- Admin, TenantAdmin, AuditLog, and Reports.

## Dependencies / Related findings

- `API-002-completed-exports-are-not-downloadable-or-retired.md`

## Recommendation

Make audit coverage a cross-cutting invariant for Wallet HTTP and background operations.

## Acceptance criteria

- Every REQ-061-021 action has success and denial audit coverage.
- Events identify tenant, guard, actor, target, reason, and correlation.
- Sensitive notes, keys, and financial metadata remain redacted.
