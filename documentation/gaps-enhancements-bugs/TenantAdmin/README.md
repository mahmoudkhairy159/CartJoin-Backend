# TenantAdmin Module Audit

**Reviewed:** Admin/Tenant routes and controller middleware; ACL definitions; FormRequests and validation envelope; service/repository boundaries; tenant-role and staff models/scopes; migrations and backfill; import/export/preview jobs; login integration; resources; provider bindings; feature tests; tenant/owner BRS; module documentation; specs 028 and 077

## Summary

- Critical: 1 · High: 3 · Medium: 6 · Low: 0 · **Total: 10**
- **Status (2026-08-14 review-and-refactor pass):** 8 fixed · 1 partially fixed · 1 deferred to spec-kit pipeline

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-import-creates-accounts-with-a-universal-password.md) | Import creates active staff accounts with a universal password | sec | critical | P0 | fixed (resolved differently than proposed) |
| [TENANCY-001](TENANCY-001-platform-admin-can-assign-a-foreign-tenant-role.md) | Platform Admin can assign another tenant's role to a staff account | tenancy | high | P1 | fixed |
| [SEC-002](SEC-002-import-logs-plaintext-passwords.md) | Tenant-admin import logs plaintext row passwords | sec | high | P1 | fixed |
| [GAP-001](GAP-001-tenant-owners-cannot-manage-roles.md) | Tenant owners cannot create or manage their own roles | gap | high | P1 | fixed |
| [AUTH-001](AUTH-001-show-actions-require-update-permission.md) | TenantAdmin show actions require update permission | auth | medium | P1 | fixed |
| [DATA-001](DATA-001-platform-validation-conflicts-with-tenant-uniqueness.md) | Platform validation conflicts with per-tenant uniqueness | data | medium | P1 | fixed |
| [GAP-002](GAP-002-branch-limited-admin-scope-is-not-implemented.md) | Branch-limited tenant-admin scope is not implemented | gap | medium | P2 | open — deferred to spec-kit pipeline |
| [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md) | Exports and import previews run synchronously | perf | medium | P2 | partially-fixed (export queued; preview still synchronous) |
| [ARCH-001](ARCH-001-import-jobs-use-the-default-queue.md) | Import jobs use the default queue instead of imports | arch | medium | P2 | fixed |
| [DATA-002](DATA-002-profile-gender-uses-a-database-enum.md) | Tenant-admin profile gender uses a database-native enum | data | medium | P2 | fixed |

## Coverage notes

- Verified that historical spec 028's role partition/backfill, tenant role read isolation, staff import ownership, OTP rollback, service ownership checks, permission response, strict types, and PHPUnit suite registration are present in live code; those resolved defects were not re-filed.
- Confirmed tenant-owned staff, role, and address models use the canonical automatic-scope trait and repository reads retain the shared explicit predicate.
- The default-off tenancy switch also leaves TenantAdmin tenant-surface repository reads fail-closed; this is carried to the shared BaseModule/Core finding because the root cause is cross-module infrastructure, not duplicated here.
- Ambiguous tenant-admin login for duplicate per-tenant identifiers is carried to Auth, which owns the login flow.
- Missing staff/role/export audit events are carried to AuditLog as the behavior-owning module.
- Tests were inspected but not run, per repository instruction.

