# User Module Audit

**Reviewed:** Admin/Tenant/User routes and controller middleware; ACL catalogs; FormRequests; profile, lifecycle, address, image, import/export, and identity services; repositories, models, observers, enums, resources, migrations, events, and jobs; Auth login/phone/social integrations; shared tenancy/query/file/import helpers; feature tests; customer requirements and workflows; module documentation; specs 026, 029, and 077

## Summary

- Critical: 1 · High: 5 · Medium: 10 · Low: 0 · **Total: 16**
- Status as of 2026-08-14: 14 fixed, 1 partially fixed (TENANCY-001 — OTP/reset flows still need tenant scoping), 1 already fixed pre-audit-close (PERF-001).

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-imports-create-verified-accounts-with-a-universal-password.md) | Imports create verified accounts with a universal password | sec | critical | P0 | fixed (resolved differently) |
| [TENANCY-001](TENANCY-001-tenant-scoped-identities-use-tenant-agnostic-login.md) | Tenant-scoped identities use tenant-agnostic login | tenancy | high | P1 | partially fixed |
| [SEC-002](SEC-002-profile-phone-replacement-preserves-stale-verification.md) | Profile phone replacement preserves stale verification | sec | high | P1 | fixed (resolved differently) |
| [SEC-003](SEC-003-oauth-provider-tokens-are-stored-in-plaintext.md) | OAuth provider tokens are stored in plaintext | sec | high | P1 | fixed (resolved differently) |
| [SEC-004](SEC-004-import-diagnostics-log-plaintext-passwords.md) | Import diagnostics log plaintext passwords | sec | high | P1 | fixed |
| [BUG-001](BUG-001-preferences-route-targets-a-missing-controller-method.md) | Preferences route targets a missing controller method | bug | medium | P1 | fixed |
| [BUG-002](BUG-002-import-override-and-per-tenant-duplicates-are-rejected.md) | Import override and per-tenant duplicates are rejected | bug | high | P1 | fixed |
| [BUG-003](BUG-003-self-deleted-users-remain-visible-and-mutable.md) | Self-deleted users remain visible and mutable | bug | medium | P1 | fixed |
| [BUG-004](BUG-004-update-endpoints-report-success-after-persistence-failure.md) | Update endpoints report success after persistence failure | bug | medium | P1 | fixed (resolved differently) |
| [AUTH-001](AUTH-001-admin-user-detail-requires-update-permission.md) | Admin user detail requires update permission | auth | medium | P1 | fixed |
| [AUTH-002](AUTH-002-tenant-import-and-export-lack-independent-permissions.md) | Tenant import and export lack independent permissions | auth | medium | P1 | fixed |
| [DATA-001](DATA-001-address-area-and-phone-values-are-not-validated.md) | Address Area and phone values are not validated | data | medium | P2 | fixed |
| [DATA-002](DATA-002-preferred-language-uses-a-database-enum.md) | Preferred language uses a database-native enum | data | medium | P2 | fixed |
| [DATA-003](DATA-003-avatar-replacement-is-not-transactional-with-storage.md) | Avatar replacement is not transactional with storage | data | medium | P2 | fixed |
| [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md) | Exports and import previews run synchronously | perf | medium | P2 | fixed |
| [ARCH-001](ARCH-001-import-jobs-run-on-the-default-queue.md) | Import jobs run on the default queue | arch | medium | P2 | fixed |

## Coverage notes

- Verified that spec 029's self-service address CRUD/default routes, owner-scoped 404 behavior, dead User-side FCM cleanup, strict-types work, and registered feature tests are live; those resolved defects were not re-filed.
- The identity finding is the module-specific fallout of a new composite-unique migration and tenant-agnostic identity repository, not a restatement of spec 077's global-scope rollout.
- Auth-owned broken social-account creation and FCM-token registration are carried to Auth rather than duplicated here.
- Issued-token revocation after account status/removal changes is carried to Auth; durable account/security audit events are carried to AuditLog.
- Tests were inspected but not run, per repository instruction.
