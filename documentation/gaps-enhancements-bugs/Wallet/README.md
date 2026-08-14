# Wallet Module Audit

**Reviewed:** all Admin, Tenant, User, and intentionally empty Vendor routes; guards and ACL catalogs; controllers and FormRequests; service/integration contracts; account, ledger, checkout, refund, adjustment, reporting, reconciliation, and audit services; nine repositories; resources, models, enums, exceptions, notifications, events/listeners, jobs/schedules, configuration, and twelve migrations; Payment/Order/Refund cross-module handoffs; all six live Wallet tests; spec 061 design/task artifacts; module, API, tenancy, finance, and actor documentation; root status matrix and all four maintained Postman collections

## Summary

- Critical: 2 (1 fixed, 1 partially mitigated) · High: 7 (3 fixed, 1 migration authored not run, 3 open)
  · Medium: 10 (1 fixed, 9 open) · Low: 1 (open) · **Total: 20**
- Remediation pass 2026-08-14: fixed BUG-001, BUG-003, BUG-004, BUG-008, API-001; partially
  mitigated BUG-002; authored (not executed) the DATA-001 migration. Remaining findings are
  unchanged and still require dedicated follow-up — see each file's own Status line.

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-mixed-tender-wallet-destination-refunds-overcredit-customers.md) | Mixed-tender Wallet-destination refunds overcredit customers | bug | critical | P0 | fixed |
| [BUG-002](BUG-002-wallet-capture-failure-leaves-paid-orders-pending.md) | Wallet capture failure leaves paid orders pending | bug | critical | P0 | partially mitigated |
| [BUG-003](BUG-003-tax-is-counted-twice-in-wallet-allocation-and-restoration.md) | Tax is counted twice in Wallet allocation and restoration | bug | high | P1 | fixed |
| [BUG-004](BUG-004-repeated-partial-refunds-can-permanently-lose-wallet-value.md) | Repeated partial refunds can permanently lose Wallet value | bug | high | P1 | fixed |
| [BUG-005](BUG-005-note-only-case-resolution-can-hide-liability-and-enable-closure.md) | Note-only case resolution can hide liability and enable closure | bug | high | P1 | open |
| [API-001](API-001-wallet-domain-errors-render-as-http-500.md) | Wallet domain errors render as HTTP 500 | api | high | P1 | fixed |
| [BUG-006](BUG-006-reconciliation-can-create-false-cases-during-valid-posting.md) | Reconciliation can create false cases during valid posting | bug | high | P1 | open |
| [BUG-007](BUG-007-export-retries-cannot-recover-processing-jobs.md) | Export retries cannot recover processing jobs | bug | high | P1 | open |
| [DATA-001](DATA-001-financial-invariants-and-order-linkage-are-not-database-enforced.md) | Financial invariants and order linkage are not database-enforced | data | high | P1 | migration authored, not run |
| [GAP-001](GAP-001-reconciliation-misses-authoritative-links-and-has-no-recovery-workflow.md) | Reconciliation misses authoritative links and has no recovery workflow | gap | medium | P2 | open |
| [BUG-008](BUG-008-expired-adjustments-remain-pending.md) | Expired adjustments remain pending | bug | medium | P2 | fixed |
| [BUG-009](BUG-009-exports-ignore-filters-truncate-silently-and-can-corrupt-csv.md) | Exports ignore filters, truncate silently, and can corrupt CSV | bug | medium | P2 | open |
| [API-002](API-002-completed-exports-are-not-downloadable-or-retired.md) | Completed exports are not downloadable or retired | api | medium | P2 | open |
| [GAP-002](GAP-002-adjustments-have-no-exposure-limit-or-storage-bounds.md) | Adjustments have no exposure limit or storage bounds | gap | medium | P2 | open |
| [AUDIT-001](AUDIT-001-privileged-reads-exports-and-denials-are-not-audited.md) | Privileged reads, exports, and denials are not audited | audit | medium | P2 | open |
| [OPS-001](OPS-001-queued-listeners-bypass-suspended-tenant-work-policy.md) | Queued listeners bypass suspended-tenant work policy | ops | medium | P2 | open |
| [ENH-001](ENH-001-wallet-events-and-notifications-are-inert.md) | Wallet events and notifications are inert | enh | medium | P2 | open |
| [ARCH-001](ARCH-001-wallet-bypasses-repository-and-resource-contracts.md) | Wallet bypasses repository and resource contracts | arch | medium | P2 | open |
| [TEST-001](TEST-001-wallet-test-suite-omits-most-live-contracts.md) | Wallet test suite omits most live contracts | test | medium | P2 | open |
| [DOC-001](DOC-001-wallet-status-api-reference-and-postman-are-stale.md) | Wallet status, API reference, and Postman are stale | doc | low | P3 | open |

## Coverage notes

- Guarded Admin, Tenant, and User route mounting is coherent; Vendor is intentionally empty. Explicit tenant predicates are broadly present and prevent a demonstrated cross-tenant listener query, so the queue finding is limited to inactive-tenant background-work governance.
- Ledger/hold/payment exact-once keys, account locking, immutable ledger guards, deterministic largest-remainder allocation, state-idempotent release/expiry, maker-checker separation, and ordinary failure/cancellation listeners are implemented and were not re-filed generically.
- Liability snapshot duplicate rows, raw response-field drift, and adjustment-model immutability are retained as lower-order convergence concerns rather than split into extra findings; the report focuses on distinct user, financial, compliance, and operational outcomes.
- Tests were inspected but not run, per repository instruction.
