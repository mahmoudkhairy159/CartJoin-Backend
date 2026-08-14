# VendorAdmin Module Audit

**Reviewed:** Admin/Vendor routes and controller middleware; ACL definitions; FormRequests; service/repository/model boundaries; vendor-role ownership; staff/profile/address/invite migrations; import/export/preview jobs and Laravel Excel queue behavior; Auth login integration; resources; provider bindings; feature tests; vendor-admin BRS; module documentation; specs 031 and 077

## Summary

- Critical: 2 · High: 5 · Medium: 5 · Low: 0 · **Total: 12**
- **Resolved: 11 · Partially resolved: 1** (PERF-001 — export queued, import
  preview left synchronous; no status/download polling infrastructure).
- None of these fixes were run against tests or migrated (per repository
  instruction — see each finding's Resolution section for what still needs
  verification/regression coverage).

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-delegated-staff-can-escalate-to-full-vendor-access.md) | Delegated staff can escalate to full vendor access | sec | critical | P0 | resolved |
| [TENANCY-001](TENANCY-001-vendor-portal-import-can-write-another-vendors-staff.md) | Vendor-portal import can write another vendor's staff | tenancy | critical | P0 | resolved |
| [TENANCY-002](TENANCY-002-platform-writes-do-not-correlate-staff-role-and-address-vendors.md) | Platform writes do not correlate staff, role, and address vendors | tenancy | high | P1 | resolved |
| [SEC-002](SEC-002-import-errors-log-plaintext-passwords.md) | Import errors log plaintext passwords | sec | high | P1 | resolved |
| [SEC-003](SEC-003-import-bypasses-the-staff-password-policy.md) | Import bypasses the staff password policy | sec | high | P1 | resolved |
| [BUG-001](BUG-001-import-job-completes-before-queued-chunks.md) | Import job completes before queued chunks | bug | high | P1 | resolved |
| [GAP-001](GAP-001-vendor-team-invitation-flow-is-not-implemented.md) | Vendor-team invitation flow is not implemented | gap | high | P1 | resolved |
| [AUTH-001](AUTH-001-show-actions-require-update-permission.md) | Show actions require update permission | auth | medium | P1 | resolved |
| [PERF-001](PERF-001-exports-and-import-previews-run-synchronously.md) | Exports and import previews run synchronously | perf | medium | P2 | partially-resolved |
| [BUG-002](BUG-002-soft-removed-staff-remain-in-normal-management-queries.md) | Soft-removed staff remain in normal management queries | bug | medium | P1 | resolved |
| [DATA-001](DATA-001-profile-gender-uses-a-database-enum.md) | Vendor-admin profile gender uses a database-native enum | data | medium | P2 | resolved |
| [GAP-002](GAP-002-vendor-portal-cannot-manage-roles.md) | Vendor portal cannot manage roles | gap | medium | P2 | resolved |

## Coverage notes

- Verified that historical spec 031's approved workspace middleware, vendor-owned role migration/read scope, 403 response, soft remove/restore behavior, ACL coordination, strict types, and registered feature tests are present; those resolved defects were not re-filed.
- The vendor-import finding is a concrete asynchronous ownership bypass, not a restatement of spec 077's global automatic-scope rollout.
- Already-issued JWT revocation after deactivation/removal is carried to Auth, which owns token lifecycle.
- Missing team/role/invite audit events are carried to AuditLog.
- Tests were inspected but not run, per repository instruction.
- Follow-up review pass re-verified all 12 fixes against the live code
  (not just each finding's Resolution text) and confirmed every status above
  is accurate. Three small consistency nits were closed in the same pass:
  the Admin surface's `permissions.*` role validation now allowlists
  against `VendorAclPermissionKeys::all()` (it previously accepted any
  string, unlike the Vendor-portal surface added for GAP-002), a redundant
  duplicate privilege check in `VendorAdminPrivilegePolicy::assertCanUpdateStaff()`
  was removed, and an out-of-order `use` import in the `VendorAdmin` model
  was fixed. None of these were separate findings — no new finding files
  were filed. Regression tests still remain unwritten for all 12 fixes
  (SEC-001 grant-ceiling, TENANCY-001 vendor-scoped import, GAP-001 invite
  flow, GAP-002 role CRUD, etc.) — this is the largest residual risk.

