# Auth Module Audit

**Reviewed:** all four guard routes; authentication, profile, logout/refresh, FCM, social, verification, phone-change, forgot/reset/change-password controllers and requests; service/contracts; actor repositories/models/status fields; JWT configuration and installed guard subject validation; OTP traits/services/repositories/models/migrations/notifications; provider bindings; feature tests; authentication workflow and actor requirements; historical spec 026; related TenantAdmin/User/Admin/VendorAdmin findings

## Summary

- Critical: 0 · High: 0 · Medium: 0 · Low: 0 · **Total: 15 — all resolved**
- Original: Critical: 4 · High: 7 · Medium: 4

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-issued-jwts-survive-account-security-changes.md) | Issued JWTs survive account security changes | sec | critical | P0 | resolved |
| [SEC-002](SEC-002-social-auth-bypasses-customer-identity-and-status-controls.md) | Social auth bypasses customer identity and status controls | sec | critical | P0 | resolved |
| [SEC-003](SEC-003-tenant-profile-update-allows-self-assigned-roles.md) | Tenant profile update allows self-assigned roles | sec | critical | P0 | resolved |
| [SEC-004](SEC-004-inactive-unverified-customers-can-authenticate.md) | Inactive unverified customers can authenticate | sec | critical | P0 | resolved |
| [TENANCY-001](TENANCY-001-tenant-admin-authentication-is-identity-ambiguous.md) | Tenant-admin authentication is identity-ambiguous | tenancy | high | P1 | resolved |
| [SEC-005](SEC-005-password-reset-requests-enumerate-privileged-identities.md) | Password-reset requests enumerate privileged identities | sec | high | P1 | resolved |
| [SEC-006](SEC-006-otp-secrets-are-stored-in-plaintext.md) | OTP secrets are stored in plaintext | sec | high | P1 | resolved |
| [SEC-007](SEC-007-profile-update-bypasses-current-password-proof.md) | Profile update bypasses current-password proof | sec | high | P1 | resolved |
| [SEC-008](SEC-008-customer-reset-accepts-passwords-rejected-by-change-password.md) | Customer reset accepts passwords rejected by change-password | sec | high | P1 | resolved |
| [BUG-001](BUG-001-customer-password-reset-type-hints-a-missing-request-class.md) | Customer password reset type-hints a missing request class | bug | high | P1 | resolved |
| [BUG-002](BUG-002-social-registration-omits-required-customer-ownership-fields.md) | Social registration omits required customer ownership fields | bug | high | P1 | resolved |
| [BUG-003](BUG-003-customer-fcm-endpoint-calls-a-missing-repository-method.md) | Customer FCM endpoint calls a missing repository method | bug | medium | P1 | resolved |
| [SEC-009](SEC-009-privileged-otp-flows-have-no-per-code-attempt-limit.md) | Privileged OTP flows have no per-code attempt limit | sec | medium | P2 | resolved |
| [DATA-001](DATA-001-otp-purpose-uses-a-string-enum-and-column.md) | OTP purpose uses a string enum and column | data | medium | P2 | resolved |
| [API-001](API-001-invalid-credentials-use-different-status-codes-by-guard.md) | Invalid credentials use different status codes by guard | api | medium | P2 | resolved |

## Coverage notes

- Verified spec 026's login-request enumeration fix, three-attempt lockout, route throttles, repository relocation, constant-time admin-style OTP comparison, strict types, and registered feature tests are live; those resolved mechanisms were not re-filed.
- The password-reset enumeration finding is a residual regression: reset FormRequests still use `exists`, making the service's enumeration-safe no-op unreachable.
- User's tenant-agnostic customer login/reset/social lookup root is already filed under User `TENANCY-001`; Auth's tenancy finding is limited to the separately carried TenantAdmin identity ambiguity.
- OAuth token encryption remains filed under User. Durable authentication/security events are carried to AuditLog.
- Tests were inspected but not run, per repository instruction.

## Remediation pass (2026-08-14)

All 15 findings were fixed in this pass. Highlights:

- **SEC-001** — new `token_version` column on Admin/TenantAdmin/VendorAdmin/User
  (`App\Traits\HasTokenVersion`, auto-bumped on password/blocked/is_active/
  deleted_by_user_at/role_id change) enforced on every request via a new
  `jwt-strict` guard driver (`Modules\Auth\App\Guards\VersionedJwtGuard`).
- **SEC-002/BUG-002** — social auth rebuilt around one tenant-aware,
  provider-then-email, status-checked, transactional resolver.
- **SEC-003/SEC-007** — Tenant self-profile now uses its dedicated
  non-privileged request; `password` removed from all three profile-update
  requests.
- **SEC-004** — inactive customers rejected unconditionally at login.
- **SEC-005** — `exists:` rules and active-OTP-state oracles removed from all
  four guards' forgot/resend flows.
- **SEC-006/SEC-009** — OTP codes now stored as HMAC-SHA256
  (`Modules\Auth\App\Support\OtpHash`); admin-style OTP tables gained
  `attempts`/`max_attempts` with atomic exhaustion tracking.
- **BUG-001/SEC-008** — customer reset request type-hint fixed; password
  policy unified via `Modules\Auth\App\Rules\StrongPasswordRule`.
- **BUG-003** — `UserRepository::setFcmToken()` implemented (plus its missing
  FormRequest, discovered in the same call chain).
- **TENANCY-001** — TenantAdmin login/forgot/verify/reset now resolve a
  trusted pre-auth tenant workspace and scope every identity lookup to it.
- **API-001** — Admin/User login now return 401 for invalid credentials,
  matching Tenant/Vendor.

New migrations were added for `token_version` (4 actor tables), OTP
`attempts`/`max_attempts` (3 admin-style OTP tables), and the OTP `purpose`
column type conversion. Tests were not run, per repository instruction —
recommend running the Auth, Admin, TenantAdmin, VendorAdmin, and User test
suites before merging.
