# Auth Module Audit

**Reviewed:** all four guard routes; authentication, profile, logout/refresh, FCM, social, verification, phone-change, forgot/reset/change-password controllers and requests; service/contracts; actor repositories/models/status fields; JWT configuration and installed guard subject validation; OTP traits/services/repositories/models/migrations/notifications; provider bindings; feature tests; authentication workflow and actor requirements; historical spec 026; related TenantAdmin/User/Admin/VendorAdmin findings

## Summary

- Critical: 4 · High: 7 · Medium: 4 · Low: 0 · **Total: 15**

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [SEC-001](SEC-001-issued-jwts-survive-account-security-changes.md) | Issued JWTs survive account security changes | sec | critical | P0 | open |
| [SEC-002](SEC-002-social-auth-bypasses-customer-identity-and-status-controls.md) | Social auth bypasses customer identity and status controls | sec | critical | P0 | open |
| [SEC-003](SEC-003-tenant-profile-update-allows-self-assigned-roles.md) | Tenant profile update allows self-assigned roles | sec | critical | P0 | open |
| [SEC-004](SEC-004-inactive-unverified-customers-can-authenticate.md) | Inactive unverified customers can authenticate | sec | critical | P0 | open |
| [TENANCY-001](TENANCY-001-tenant-admin-authentication-is-identity-ambiguous.md) | Tenant-admin authentication is identity-ambiguous | tenancy | high | P1 | open |
| [SEC-005](SEC-005-password-reset-requests-enumerate-privileged-identities.md) | Password-reset requests enumerate privileged identities | sec | high | P1 | open |
| [SEC-006](SEC-006-otp-secrets-are-stored-in-plaintext.md) | OTP secrets are stored in plaintext | sec | high | P1 | open |
| [SEC-007](SEC-007-profile-update-bypasses-current-password-proof.md) | Profile update bypasses current-password proof | sec | high | P1 | open |
| [SEC-008](SEC-008-customer-reset-accepts-passwords-rejected-by-change-password.md) | Customer reset accepts passwords rejected by change-password | sec | high | P1 | open |
| [BUG-001](BUG-001-customer-password-reset-type-hints-a-missing-request-class.md) | Customer password reset type-hints a missing request class | bug | high | P1 | open |
| [BUG-002](BUG-002-social-registration-omits-required-customer-ownership-fields.md) | Social registration omits required customer ownership fields | bug | high | P1 | open |
| [BUG-003](BUG-003-customer-fcm-endpoint-calls-a-missing-repository-method.md) | Customer FCM endpoint calls a missing repository method | bug | medium | P1 | open |
| [SEC-009](SEC-009-privileged-otp-flows-have-no-per-code-attempt-limit.md) | Privileged OTP flows have no per-code attempt limit | sec | medium | P2 | open |
| [DATA-001](DATA-001-otp-purpose-uses-a-string-enum-and-column.md) | OTP purpose uses a string enum and column | data | medium | P2 | open |
| [API-001](API-001-invalid-credentials-use-different-status-codes-by-guard.md) | Invalid credentials use different status codes by guard | api | medium | P2 | open |

## Coverage notes

- Verified spec 026's login-request enumeration fix, three-attempt lockout, route throttles, repository relocation, constant-time admin-style OTP comparison, strict types, and registered feature tests are live; those resolved mechanisms were not re-filed.
- The password-reset enumeration finding is a residual regression: reset FormRequests still use `exists`, making the service's enumeration-safe no-op unreachable.
- User's tenant-agnostic customer login/reset/social lookup root is already filed under User `TENANCY-001`; Auth's tenancy finding is limited to the separately carried TenantAdmin identity ambiguity.
- OAuth token encryption remains filed under User. Durable authentication/security events are carried to AuditLog.
- Tests were inspected but not run, per repository instruction.
