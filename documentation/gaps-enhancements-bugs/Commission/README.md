# Commission Module Audit

**Reviewed:** Admin, Tenant, and Vendor routes, guards, ACLs, controllers, requests and resources; rule resolution, preview, capture, reversal, manual-adjustment, settlement, reporting, and export flows; models, repositories, queries, events/listeners, jobs, configuration, six migrations, and all seven live tests; Order, Refund, Settings, Vendor, and SettlementPayout integration points; spec 057 design/task artifacts; module, API, finance, actor, status-matrix, and Postman documentation

## Summary

- Open: Critical 0 · High 4 · Medium 8 · Low 1
- Partially fixed: High 1
- Fixed: Critical 2 · High 3 · Medium 2
- **Total: 20**

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-cross-tenant-adjustment-links-corrupt-reversal-headroom.md) | Cross-tenant adjustment links corrupt reversal headroom | bug | critical | P0 | fixed |
| [BUG-002](BUG-002-concurrent-refunds-can-jointly-over-reverse-commission.md) | Concurrent refunds can jointly over-reverse commission | bug | critical | P0 | fixed |
| [BUG-003](BUG-003-full-reversals-do-not-mark-commission-reversed.md) | Full reversals do not mark commission reversed | bug | high | P1 | fixed |
| [BUG-004](BUG-004-manual-adjustments-distort-refund-clawback-caps.md) | Manual adjustments distort refund clawback caps | bug | high | P1 | fixed |
| [BUG-005](BUG-005-capture-failures-are-logged-and-permanently-acknowledged.md) | Capture failures are logged and permanently acknowledged | bug | high | P1 | open |
| [BUG-006](BUG-006-queued-capture-uses-mutable-product-ownership-and-category.md) | Queued capture uses mutable product ownership and category | bug | high | P1 | open |
| [BUG-007](BUG-007-rule-activation-and-concurrent-inserts-can-create-ambiguity.md) | Rule activation and concurrent inserts can create ambiguity | bug | high | P1 | open |
| [BUG-008](BUG-008-pending-commission-is-immediately-settlement-eligible.md) | Pending commission is immediately settlement-eligible | bug | high | P1 | partially-fixed |
| [DATA-001](DATA-001-commission-snapshots-and-adjustments-are-not-append-only.md) | Commission snapshots and adjustments are not append-only | data | high | P1 | open |
| [BUG-009](BUG-009-concurrent-capture-violates-idempotent-return-contract.md) | Concurrent capture violates the idempotent return contract | bug | medium | P2 | open |
| [BUG-010](BUG-010-shipping-inclusive-preview-and-capture-disagree.md) | Shipping-inclusive preview and capture disagree | bug | medium | P2 | open |
| [BUG-011](BUG-011-category-reports-rewrite-history-from-current-products.md) | Category reports rewrite history from current products | bug | medium | P2 | open |
| [BUG-012](BUG-012-clawback-ratio-mixes-all-adjustment-types-and-signs.md) | Clawback ratio mixes all adjustment types and signs | bug | medium | P2 | fixed |
| [API-001](API-001-export-endpoint-produces-no-downloadable-export.md) | Export endpoint produces no downloadable export | api | medium | P2 | open |
| [GAP-001](GAP-001-admin-reporting-omits-aggregate-and-partial-date-contracts.md) | Admin reporting omits aggregate and partial-date contracts | gap | medium | P2 | open |
| [DATA-002](DATA-002-financial-events-dispatch-before-transaction-commit.md) | Financial events dispatch before transaction commit | data | medium | P2 | fixed |
| [GAP-002](GAP-002-manual-adjustments-have-no-exposure-or-storage-bounds.md) | Manual adjustments have no exposure or storage bounds | gap | medium | P2 | open |
| [ARCH-001](ARCH-001-http-and-service-layers-bypass-module-boundaries.md) | HTTP and service layers bypass module boundaries | arch | medium | P2 | open |
| [TEST-001](TEST-001-commission-tests-miss-concurrency-http-and-job-contracts.md) | Commission tests miss concurrency, HTTP, and job contracts | test | medium | P2 | open |
| [DOC-001](DOC-001-commission-api-status-postman-and-task-records-are-stale.md) | Commission API, status, Postman, and task records are stale | doc | low | P3 | open |

## Coverage notes

- Vendor reads are correctly dual-scoped to the authenticated vendor and resolved approved tenant workspace; wrong-scope details return 404. Tenant capture verifies order ownership before invoking the shared service.
- Rule precedence, bcmath calculation, refund-event uniqueness, per-unit tax reconstruction, Commission exception rendering, tenant-aware export job context, and SettlementPayout source-event deduplication are materially implemented and were not re-filed generically.
- Tests were inspected but not run, per repository instruction.
