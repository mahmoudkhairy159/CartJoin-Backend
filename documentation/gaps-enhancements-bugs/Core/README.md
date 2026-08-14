# Core Module Audit

**Reviewed:** all four API route surfaces; route-provider middleware; admin/tenant/user/vendor Color, Tag, CoreConfig, import-template, and presigned-upload controllers; ACL catalogs; FormRequests; services/contracts/provider bindings; repositories/models/filters/resources; Core migrations/seeders/config registry; presigned S3 signer/registry/DTO/helpers and downstream temp-file utilities; working-hours consumers; shared action-tracking trait and Laravel boot mechanics; events/export scaffolding; registered Core tests; documentation, dependency graph, tenancy guidance, and historical specs 022/062

## Summary

- Critical: 0 · High: 2 · Medium: 12 · Low: 1 · **Total: 15**
- Status: fixed 11 · partial 1 · open 3 (updated 2026-08-14)

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-presigned-uploads-are-unbounded-and-unowned.md) | Presigned uploads are unbounded and unowned | sec | high | P1 | partial |
| [BUG-001](BUG-001-core-config-bulk-updates-are-non-atomic.md) | CoreConfig bulk updates are non-atomic | bug | high | P1 | fixed |
| [AUTH-001](AUTH-001-core-utility-routes-bypass-required-rbac.md) | Core utility routes bypass required RBAC | auth | medium | P2 | fixed |
| [BUG-002](BUG-002-guest-reference-data-routes-are-unreachable.md) | Guest reference-data routes are unreachable | bug | medium | P2 | fixed |
| [BUG-003](BUG-003-presigned-upload-registry-accepts-a-missing-model.md) | Presigned upload registry accepts a missing model | bug | medium | P2 | fixed |
| [SEC-002](SEC-002-core-controllers-disclose-raw-exception-details.md) | Core controllers disclose raw exception details | sec | medium | P2 | fixed |
| [BUG-004](BUG-004-color-title-validation-exceeds-database-capacity.md) | Color title validation exceeds database capacity | bug | medium | P2 | fixed |
| [DATA-001](DATA-001-tag-uniqueness-is-not-database-enforced.md) | Tag uniqueness is not database-enforced | data | medium | P2 | fixed |
| [BUG-005](BUG-005-action-tracking-registers-model-listeners-twice.md) | Action tracking registers model listeners twice | bug | medium | P2 | fixed |
| [DATA-002](DATA-002-working-hours-have-no-deletion-lifecycle.md) | Working hours have no deletion lifecycle | data | medium | P2 | fixed |
| [DATA-003](DATA-003-working-hours-accept-invalid-slot-intervals.md) | Working hours accept invalid slot intervals | data | medium | P2 | fixed |
| [ARCH-001](ARCH-001-tenant-bypasses-the-working-hours-service-contract.md) | Tenant bypasses the working-hours service contract | arch | medium | P2 | fixed |
| [DATA-004](DATA-004-core-closed-sets-use-string-and-native-enum-columns.md) | Core closed sets use string and native enum columns | data | medium | P2 | open |
| [TEST-001](TEST-001-core-tests-are-stale-and-miss-critical-regressions.md) | Core tests are stale and miss critical regressions | test | medium | P2 | open |
| [DOC-001](DOC-001-core-documentation-contradicts-live-dependencies-and-models.md) | Core documentation contradicts live dependencies and models | doc | low | P3 | open |

## Coverage notes

- Verified spec 022's service bindings, upload guard/permission gates, `CustomBaseRepository`, enum helpers, and admin Color show route are live; they were not re-filed.
- Verified spec 062's vendor guard, per-route permissions, shared approved-workspace middleware, and safe config allowlist are live.
- Color, Tag, and CoreConfig remain deliberately platform-wide; no tenant-filter finding was created for those rows.
- Generic automatic tenancy-scope work already tracked by spec 077 was not duplicated.
- Import/export tables remain documented forward scaffolding; missing generic endpoints were not treated as a defect.
- Tests were inspected but not run, per repository instruction.
