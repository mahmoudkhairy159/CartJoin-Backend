# Vendor Module Audit

**Reviewed:** Admin/Tenant/Vendor/User routes and controller middleware; ACL definitions; FormRequests; service/repository/model boundaries; tenant-vendor state machine; vendor addresses/documents/payout accounts; migrations; import/export jobs and Laravel Excel queue behavior; storage lifecycle; resources; provider bindings; feature tests; vendor/settlement business rules; module documentation; specs 030 and 077

## Summary

- Critical: 3 · High: 4 · Medium: 4 · Low: 0 · **Total: 11**
- All 11 findings fixed 2026-08-14 — see each file's **Resolution** note for the code changes and rationale.

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-verified-payout-destination-can-change-without-reverification.md) | Verified payout destination can change without re-verification | bug | critical | P0 | fixed |
| [TENANCY-001](TENANCY-001-storefront-vendor-and-address-reads-ignore-tenant-approval.md) | Storefront vendor and address reads ignore tenant approval | tenancy | critical | P0 | fixed |
| [TENANCY-002](TENANCY-002-tenant-address-query-admits-another-tenants-address.md) | Tenant address query admits another tenant's address | tenancy | critical | P0 | fixed |
| [SEC-001](SEC-001-payout-account-references-are-stored-in-plaintext.md) | Payout account references are stored in plaintext | sec | high | P1 | fixed |
| [DATA-001](DATA-001-tenant-vendor-transitions-are-race-prone.md) | Tenant-vendor transitions are race-prone | data | high | P1 | fixed |
| [BUG-002](BUG-002-queued-vendor-import-reports-success-before-chunks-run.md) | Queued vendor import reports success before chunks run | bug | high | P1 | fixed |
| [DATA-002](DATA-002-file-replacement-and-deletion-are-not-transactional.md) | File replacement and deletion are not transactional | data | high | P1 | fixed |
| [DATA-003](DATA-003-transition-audit-provenance-is-overwritten-and-ambiguous.md) | Transition audit provenance is overwritten and ambiguous | data | medium | P1 | fixed |
| [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md) | Exports and import previews run synchronously | perf | medium | P2 | fixed |
| [AUTH-001](AUTH-001-vendor-show-requires-update-permission.md) | Vendor show requires update permission | auth | medium | P1 | fixed |
| [DATA-004](DATA-004-vendor-document-closed-sets-use-string-and-database-enum.md) | Vendor-document closed sets use strings and a database enum | data | medium | P2 | fixed |

## Coverage notes

- Verified that historical spec 030's approved vendor-workspace middleware, dual vendor/tenant scope, ACL registration, schema cleanup, translation eager loading, and PHPUnit suite registration are present in live code; those resolved defects were not re-filed.
- The storefront and tenant-address findings are concrete module query defects, not a restatement of spec 077's global automatic-scope rollout.
- Missing audit events for vendor approval, documents, payout credentials, and exports are carried to AuditLog as the behavior-owning module.
- Tests were inspected but not run, per repository instruction.

