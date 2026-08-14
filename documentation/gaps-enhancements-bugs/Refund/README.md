# Refund Module Audit

**Reviewed:** all admin, tenant, customer, and vendor routes; guards and ACL catalogs; controllers and FormRequests; service contract and full 1,173-line service; repository, filter, resources, models, enums, exceptions, event provider, and nine migrations; Payment webhook handoff; OrderReturn, Wallet, GiftCard, Loyalty, Commission, and Webhook consumers; all ten registered Refund feature-test files plus relevant consumer tests; specs 052, 059, and 061; module/API/workflow documentation; Customer, Tenant Admin, Vendor Admin, Finance Admin, and Platform Admin requirements

## Summary

- Critical: 3 · High: 6 · Medium: 9 · Low: 1 · **Total: 19**
- 2026-08-14 refactor pass: **9 fixed**, **2 partially fixed** (docs/tests —
  see their files for what remains), **8 open and deliberately deferred to
  the spec-kit pipeline** (all 3 critical findings plus the approval,
  finance-ops, notification, and architecture findings — each requires new
  subsystems/schema beyond a contained refactor, per this project's mandatory
  `/speckit.specify` → `/speckit.plan` → `/speckit.tasks` rule).

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-mixed-tender-refunds-can-overcompensate-customers.md) | Mixed-tender refunds can overcompensate customers | bug | critical | P0 | open — deferred to spec-kit pipeline |
| [BUG-002](BUG-002-downstream-failures-can-roll-back-confirmed-refunds.md) | Downstream failures can roll back confirmed refunds | bug | critical | P0 | open — deferred to spec-kit pipeline |
| [BUG-003](BUG-003-webhooks-can-settle-the-wrong-refund.md) | Webhooks can settle the wrong refund | bug | critical | P0 | open — deferred to spec-kit pipeline |
| [BUG-004](BUG-004-refund-initiation-is-not-idempotent.md) | Refund initiation is not idempotent | bug | high | P1 | fixed |
| [BUG-005](BUG-005-invalid-lines-are-silently-reallocated.md) | Invalid lines are silently reallocated | bug | high | P1 | fixed |
| [BUG-006](BUG-006-pending-refunds-have-no-recovery-path.md) | Pending refunds have no recovery path | bug | high | P1 | open — deferred to spec-kit pipeline |
| [BUG-007](BUG-007-manual-refunds-cannot-be-withdrawn.md) | Manual refunds cannot be withdrawn | bug | high | P1 | fixed |
| [AUTH-001](AUTH-001-vendor-scope-depends-on-mutable-products.md) | Vendor scope depends on mutable products | auth | high | P1 | fixed |
| [GAP-001](GAP-001-refunds-bypass-required-approval-controls.md) | Refunds bypass required approval controls | gap | high | P1 | open — deferred to spec-kit pipeline |
| [BUG-008](BUG-008-rounding-can-exceed-a-line-balance.md) | Rounding can exceed a line balance | bug | medium | P2 | fixed |
| [API-001](API-001-zero-amount-refunds-return-success.md) | Zero-amount refunds return success | api | medium | P2 | fixed |
| [DATA-001](DATA-001-refunds-do-not-identify-their-source-decision.md) | Refunds do not identify their source decision | data | medium | P2 | fixed |
| [DATA-002](DATA-002-financial-relations-lack-foreign-keys.md) | Financial relations lack foreign keys | data | medium | P2 | fixed |
| [API-002](API-002-refund-responses-hide-destination-and-audit-actors.md) | Refund responses hide destination and audit actors | api | medium | P2 | fixed |
| [GAP-002](GAP-002-finance-operations-and-reconciliation-are-missing.md) | Finance operations and reconciliation are missing | gap | medium | P2 | open — deferred to spec-kit pipeline |
| [ENH-001](ENH-001-refund-lifecycle-notifications-are-missing.md) | Refund lifecycle notifications are missing | enh | medium | P2 | open — deferred to spec-kit pipeline |
| [ARCH-001](ARCH-001-refund-bypasses-module-layer-contracts.md) | Refund bypasses module layer contracts | arch | medium | P2 | open — deferred to spec-kit pipeline |
| [TEST-001](TEST-001-refund-tests-encode-stale-and-incomplete-contracts.md) | Refund tests encode stale and incomplete contracts | test | medium | P2 | partially-fixed |
| [DOC-001](DOC-001-refund-documentation-and-postman-are-stale.md) | Refund documentation and Postman are stale | doc | low | P3 | partially-fixed |

## Coverage notes

- Tenant and customer identity are resolved from authenticated tenant context; vendor reads are dual-scoped and return 404 outside the active workspace. The generic spec 077 tenancy work was not duplicated.
- Duplicate line IDs, basic manual-settlement locking, non-failed headroom reservation, and oldest-payment-first locking are implemented and were not re-filed.
- Customer return requests and eligibility are implemented through OrderReturn; this report does not incorrectly demand a second direct customer Refund-create route.
- The absence of a dedicated Refund webhook route is intentional: Payment owns signature verification and ingress. Findings target attribution and state handoff, not route ownership.
- Tests were inspected but not run, per repository instruction.
