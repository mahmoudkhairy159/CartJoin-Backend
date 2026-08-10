# Admin Module Audit

**Reviewed:** Admin routes and controller middleware; ACL discovery; Admin/Role FormRequests; CRUD, status, import/export, and permission services; repositories, models, observers, migrations, seeders, jobs, import/export classes, resources, and feature tests; Auth password/status integration; shared base CRUD/import helpers; platform-admin requirements; module documentation; historical spec 025

## Summary

- Critical: 3 · High: 4 · Medium: 6 · Low: 0 · **Total: 13**

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-seeders-install-known-all-permission-credentials.md) | Seeders install known all-permission credentials | sec | critical | P0 | open |
| [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md) | Admin mutations permit super-admin takeover | sec | critical | P0 | open |
| [SEC-003](SEC-003-deactivate-endpoint-bypasses-rbac.md) | Deactivate endpoint bypasses RBAC | sec | critical | P0 | open |
| [SEC-004](SEC-004-import-diagnostics-log-plaintext-passwords.md) | Import diagnostics log plaintext passwords | sec | high | P1 | open |
| [SEC-005](SEC-005-imports-bypass-the-admin-password-policy.md) | Imports bypass the Admin password policy | sec | high | P1 | open |
| [BUG-001](BUG-001-import-job-finishes-before-queued-chunks.md) | Import job finishes before queued chunks | bug | high | P1 | open |
| [BUG-002](BUG-002-deactivate-route-reactivates-inactive-admins.md) | Deactivate route reactivates inactive admins | bug | medium | P1 | open |
| [AUTH-001](AUTH-001-admin-detail-requires-update-permission.md) | Admin detail requires update permission | auth | medium | P1 | open |
| [AUTH-002](AUTH-002-discovery-endpoints-bypass-read-permissions.md) | Discovery endpoints bypass read permissions | auth | medium | P1 | open |
| [DATA-001](DATA-001-deleting-an-in-use-role-orphans-admins.md) | Deleting an in-use role orphans admins | data | high | P1 | open |
| [DATA-002](DATA-002-role-payloads-accept-unknown-permission-keys.md) | Role payloads accept unknown permission keys | data | medium | P2 | open |
| [DATA-003](DATA-003-permission-type-is-a-string-closed-set.md) | Permission type is a string closed set | data | medium | P2 | open |
| [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md) | Exports and import previews run synchronously | perf | medium | P2 | open |

## Coverage notes

- Verified that spec 025's 403 envelope, outer `imports` queue assignment, random password fallback, strict-types, route-ID validation, service-level super-role delete check, and baseline test registration are live; those resolved defects were not re-filed.
- The import orchestration finding concerns the nested Laravel Excel queue created inside the repaired outer job, not a restatement of spec 025's outer queue defect.
- Issued-token invalidation after status/password/role changes is carried to Auth. Immutable role/account mutation auditing and export reason/retention governance are carried to AuditLog/Core export infrastructure rather than duplicated here.
- Generic BaseController false-success and shared file-lifecycle behavior are carried to BaseModule.
- Tests were inspected but not run, per repository instruction.
