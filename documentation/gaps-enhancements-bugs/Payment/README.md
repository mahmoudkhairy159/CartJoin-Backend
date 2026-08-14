# Payment Module Audit

**Reviewed:** admin, tenant, customer, vendor, and webhook routes; guards and ACL catalogs; controllers and FormRequests; Payment/Gateway services and contracts; repositories, filters, resources, models, factories, enums, and all nine migrations; COD, bank-transfer, system-credit, and Paymob drivers; webhook jobs, scheduler, events, listener registration, and downstream Order/Wallet/GiftCard/Refund/Webhook consumers; all five registered feature-test files; spec 051, API/module/workflow documentation, business rules, and Customer/Finance/Operations requirements; Paymob and MySQL primary documentation for external-contract verification

## Summary

- Critical: 3 · High: 13 · Medium: 9 · Low: 1 · **Total: 26**
- **Reviewed and refactored 2026-08-14**: 17 fixed, 5 partially fixed, 4 deferred (see each finding's "Resolution" section). Deferred items (DATA-003, GAP-002, TEST-001, DOC-001) are all large, independent bodies of work — a full enum/schema migration, a new reconciliation API surface, a test-suite rewrite, and a documentation pass that depends on the other three landing first — and were left `open` rather than rushed.

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-order-reconciliation-listeners-are-not-registered.md) | Order reconciliation listeners are not registered | bug | critical | P0 | fixed |
| [BUG-002](BUG-002-late-webhooks-can-regress-paid-orders.md) | Late webhooks can regress paid orders | bug | critical | P0 | fixed |
| [BUG-003](BUG-003-paymob-callback-contract-is-incompatible.md) | Paymob callback contract is incompatible | bug | critical | P0 | partially-fixed |
| [BUG-004](BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md) | Webhook processing is not atomic or retry-safe | bug | high | P1 | partially-fixed |
| [SEC-001](SEC-001-unsigned-orphans-can-poison-webhook-idempotency.md) | Unsigned orphans can poison webhook idempotency | sec | high | P0 | fixed |
| [BUG-005](BUG-005-payment-initiation-is-not-idempotent-or-compensated.md) | Payment initiation is not idempotent or compensated | bug | high | P1 | partially-fixed |
| [DATA-001](DATA-001-zero-total-settlement-races.md) | Zero-total settlement races | data | high | P1 | fixed |
| [BUG-006](BUG-006-manual-capture-transitions-race.md) | Manual capture transitions race | bug | high | P1 | fixed |
| [BUG-007](BUG-007-bank-transfer-can-be-approved-without-proof.md) | Bank transfer can be approved without proof | bug | high | P1 | fixed |
| [GAP-001](GAP-001-approvers-cannot-view-bank-transfer-proof.md) | Approvers cannot view bank-transfer proof | gap | high | P1 | fixed |
| [BUG-008](BUG-008-gateway-changes-strand-live-payments-and-refunds.md) | Gateway changes strand live payments and refunds | bug | high | P1 | partially-fixed |
| [BUG-009](BUG-009-provider-catalog-schema-and-bindings-disagree.md) | Provider catalog, schema, and bindings disagree | bug | high | P1 | fixed |
| [BUG-010](BUG-010-encrypted-gateway-config-is-invalid-mysql-json.md) | Encrypted gateway config is invalid MySQL JSON | bug | high | P0 | fixed |
| [BUG-011](BUG-011-gateway-resource-casts-an-enum-object-to-string.md) | Gateway resource casts an enum object to string | bug | high | P1 | fixed |
| [BUG-012](BUG-012-paymob-refunds-drop-idempotency.md) | Paymob refunds drop idempotency | bug | high | P0 | partially-fixed |
| [BUG-013](BUG-013-webhook-sweeper-cannot-recover-intent-only-events.md) | Webhook sweeper cannot recover intent-only events | bug | high | P1 | fixed |
| [API-001](API-001-payment-lists-bypass-their-resources.md) | Payment lists bypass their resources | api | medium | P2 | fixed |
| [BUG-014](BUG-014-payment-proof-files-are-orphaned.md) | Payment proof files are orphaned | bug | medium | P2 | fixed |
| [ARCH-001](ARCH-001-payment-bypasses-its-layer-contracts.md) | Payment bypasses its layer contracts | arch | medium | P2 | fixed (resolved differently than proposed) |
| [DATA-002](DATA-002-financial-relations-lack-foreign-keys.md) | Financial relations lack foreign keys | data | medium | P2 | fixed |
| [DATA-003](DATA-003-payment-closed-sets-use-string-native-enums.md) | Payment closed sets use string/native enums | data | medium | P2 | open (deferred) |
| [BUG-015](BUG-015-false-boolean-filters-become-true.md) | False boolean filters become true | bug | medium | P2 | fixed |
| [GAP-002](GAP-002-finance-reconciliation-surface-is-missing.md) | Finance reconciliation surface is missing | gap | medium | P2 | open (deferred) |
| [ENH-001](ENH-001-manual-rejection-does-not-notify-the-buyer.md) | Manual rejection does not notify the buyer | enh | medium | P2 | fixed |
| [TEST-001](TEST-001-payment-tests-encode-stale-contracts.md) | Payment tests encode stale contracts | test | medium | P2 | open (deferred) |
| [DOC-001](DOC-001-payment-documentation-contradicts-live-behavior.md) | Payment documentation contradicts live behavior | doc | low | P3 | open (deferred) |

## Coverage notes

- Tenant/admin/customer scope and per-action ACL middleware are present; no generic spec 077 tenancy finding was duplicated.
- The failed-webhook sweeper is scheduled every five minutes; the stale documentation claim that it is unscheduled was not filed as a functional gap.
- `system_credit` is excluded from tenant selection and used only for zero-total settlement; the defect is concurrency, not public selection.
- Vendor payment routes remain explicitly planned/unwired and were not elevated into a current defect.
- Tests were inspected but not run, per repository instruction.
