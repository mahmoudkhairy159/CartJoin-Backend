# Auth Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 026
> **Module**: `Modules/Auth/`

## Overview

`Auth` is the cross-cutting authentication module serving all four JWT guards (`admin-api`, `tenant-api`, `vendor-api`, `user-api`) with parallel login/logout/refresh/forgot-password/OTP-reset/change-password/profile flows. Confirmed via full code read: the overall Controller→Service→Repository pattern and response envelope are followed consistently across guards, but this audit found a **critical account-enumeration bug** repeated across three guards' login Form Requests, a **customer-guard brute-force gap** (User is the only guard with no lockout), **zero route-level throttling** on any brute-forceable endpoint, and **zero test coverage**. These are the highest-severity findings in the rollout so far given Auth is the platform's primary attack surface.

## Problem / Current State

`Modules/Auth/` implements, per guard, a full flow: login, logout, token refresh, forgot-password → OTP → reset, change-password, profile show/update, FCM token registration, delete-account. Also implements a User-only social login (`SocialAuthController`).

- **Login response shape**: `{data:{admin|tenant_admin|vendor_admin|user, token, expires_in_minutes}}`, consistent across all 4 guards, matching `documentation/workflows/authentication.md`.
- **Lockout behavior is inconsistent across guards**: Admin and Vendor block after 5 failed attempts, Tenant after 3, but **User (customer guard) has no lockout at all** — `AuthService::handleFailedLogin()` for User only increments a counter and never blocks (`Modules/Auth/App/Services/User/AuthService.php:171-178`).
- **Account enumeration**: three guards' login Form Requests (`AdminLoginRequest.php:16-27`, `TenantAdminLoginRequest.php:14-22`, `VendorAdminLoginRequest.php:14-22`) run a raw `DB::table()->exists()` check that returns a distinct 422 validation error for a non-existent identity *before* the login attempt logic runs at all — this both bypasses the Repository layer (Principle II) and leaks account existence, contradicting `documentation/workflows/authentication.md`'s documented no-enumeration intent. The same enumeration pattern recurs in forgot-password (`Admin/PasswordResetService.php:24-35` returns 404 for unknown identities).
- **No route-level throttling**: no `throttle:` middleware exists anywhere in `Modules/Auth/routes/*.php` — login, OTP-verify, forgot-password, and resend-OTP endpoints have no rate limit beyond the ad hoc per-model lockout counters (which don't cover OTP-verify at all).
- **Layer bypasses**: `SocialAuthController::callback()` (`Modules/Auth/App/Http/Controllers/User/SocialAuthController.php:54-88`) and `Vendor/PasswordResetService::resetPassword()` (`:72-75`) both touch the `User`/model directly instead of going through their Repository.
- **Zero test coverage**: `Modules/Auth/tests/{Feature,Unit}` contain only `.gitkeep` files; the module is not registered in `phpunit.xml`.
- **Weak OTP comparison**: `OtpDispatchTrait.php:90` uses loose `==` comparison for OTP codes instead of a constant-time comparison.

## Outcome

Auth module closes the account-enumeration vector on login and forgot-password across all guards, brings the User guard's lockout behavior in line with the other three, adds route-level throttling to every brute-forceable endpoint, routes the two layer-bypassing code paths through their Repositories, switches OTP comparison to constant-time, and establishes a baseline test suite — with zero behavior regression to the documented login/refresh/OTP/profile flows for any guard.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Login, logout, refresh, forgot/reset password, change password, profile | Platform-wide |
| Tenant Admin | `tenant-api` | Same, tenant-scoped account | Own tenant account |
| Vendor Admin | `vendor-api` | Same, vendor account | Own vendor account (tenant workspace selection is out of scope — handled by `X-Tenant-ID`, not Auth) |
| Customer | `user-api` | Same + social login, delete-account | Own account |

## User Stories

- As a **security-conscious maintainer**, I want **login and forgot-password requests to behave identically whether or not the identity exists**, so that attackers cannot enumerate valid admin/tenant-admin/vendor-admin/customer accounts.
- As a **Customer**, I want **my account to lock after repeated failed login attempts, just like Admin/Tenant/Vendor accounts do**, so that my account isn't uniquely exposed to brute-force attacks.
- As a **platform operator**, I want **login, OTP-verify, and forgot-password endpoints to be rate-limited at the route level**, so that a single client can't hammer these endpoints regardless of the per-model lockout counters.
- As a **maintainer**, I want **every Auth code path to go through its Repository**, so that data access stays consistent and testable across the module.
- As a **maintainer**, I want **the Auth module covered by feature tests**, so that authentication — the platform's most security-sensitive code — has a regression safety net.

## Functional Requirements

### Account Enumeration Prevention

**REQ-026-001**: Login attempts for Admin, Tenant Admin, and Vendor Admin guards must not reveal via a distinct response whether the submitted identity exists — invalid credentials (wrong password) and nonexistent identity must return the same generic authentication-failure response.
- Acceptance: Submitting a nonexistent email/phone and submitting a valid email with a wrong password to the same guard's login endpoint return identical HTTP status, error shape, and message.

**REQ-026-002**: Forgot-password requests must not reveal via a distinct response whether the submitted identity exists.
- Acceptance: Submitting a nonexistent identity and a valid identity to forgot-password both return the same generic "if this account exists, instructions have been sent" response shape and status.

### Brute-Force Protection Consistency

**REQ-026-003**: All four guards must lock the account after 3 consecutive failed login attempts (normalizing Admin/Vendor down from 5, and adding lockout to User which currently has none), using the same lockout mechanism and response shape across all guards.
- Acceptance: After 3 consecutive failed login attempts on any guard, further attempts are rejected with an identical-shaped lockout response across all four guards.

### Route-Level Rate Limiting

**REQ-026-004**: Login, OTP-verify, forgot-password, and resend-OTP endpoints on all four guards must be rate-limited at the route level (in addition to any per-model lockout logic).
- Acceptance: Exceeding the configured rate limit on any of these endpoints returns HTTP 429, independent of and prior to any per-model lockout check.

### Repository Layer Compliance

**REQ-026-005**: `SocialAuthController::callback()` and `Vendor/PasswordResetService::resetPassword()` must resolve/update their models through the module's Repository layer instead of querying/mutating the model directly.
- Acceptance: Both code paths produce identical outcomes (user found-or-created, password reset) to today, with all data access routed through the Repository.

### OTP Comparison Security

**REQ-026-006**: OTP code comparison must use a constant-time comparison function instead of loose `==`.
- Acceptance: OTP verification behavior (correct code passes, incorrect code fails) is unchanged; the comparison function used is timing-attack-resistant.

### Test Coverage

**REQ-026-007**: The Auth module must have a `Modules/Auth/tests/Feature` suite registered in `phpunit.xml`, covering per-guard: successful login (200), failed login with wrong password (generic failure), failed login with nonexistent identity (identical generic failure, verifying REQ-026-001), lockout after threshold (verifying REQ-026-003 for User), forgot-password for existing and nonexistent identity (identical response, verifying REQ-026-002), and rate-limit exceeded (429, verifying REQ-026-004).
- Acceptance: `php artisan test Modules/Auth` runs and passes a suite exercising all listed cases across all four guards.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Login Form Requests leak account existence via raw `DB::table()->exists()` pre-check, bypassing Repository (`AdminLoginRequest.php:16-27`, `TenantAdminLoginRequest.php:14-22`, `VendorAdminLoginRequest.php:14-22`) | `documentation/workflows/authentication.md` (no-enumeration intent) + constitution Principle II | Critical |
| Forgot-password returns 404 for unknown identity, e.g. `Admin/PasswordResetService.php:24-35` | Same as above | High |
| Customer guard has no login lockout at all (`Modules/Auth/App/Services/User/AuthService.php:171-178`) | Security-parity across guards, no direct constitution citation | High |
| No `throttle:` middleware on any Auth route (`Modules/Auth/routes/*.php`) | Brute-force protection, no direct constitution citation | High |
| No test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |
| `SocialAuthController::callback()` bypasses Repository (`Modules/Auth/App/Http/Controllers/User/SocialAuthController.php:54-88`) | Constitution Principle II | Medium |
| `Vendor/PasswordResetService::resetPassword()` bypasses Repository via `forceFill()->save()` (`:72-75`) | Constitution Principle II | Medium |
| Loose `==` OTP comparison (`OtpDispatchTrait.php:90`) | Security hardening, no direct constitution citation | Medium |
| `ResetPasswordController` passes whole `$request` instead of `->validated()` to the Service | Convention consistency | Low |
| Unreferenced dead code: `SendOtpCodeJob`/`OtpMail` (actual dispatch uses queued Notifications) | Code hygiene | Low |
| `VerificationController`/`PhoneChangeController` hardcoded to 404 | Not a gap — intentionally disabled stub, confirmed via code read | Informational |
| No permission-middleware on authenticated self-service endpoints (logout, profile, change-password) | Constitution IV wording ambiguity — self-service endpoints only require `auth:<guard>`, not a resource permission | Informational — see Clarifications |

## Success Criteria

- Login and forgot-password responses are indistinguishable between "wrong password" and "account doesn't exist" for all guards.
- Customer accounts lock after repeated failed attempts, matching the other three guards' protection level.
- All brute-forceable Auth endpoints (login, OTP-verify, forgot-password, resend-OTP) are rate-limited at the route level, returning 429 when exceeded.
- No direct model access remains in `SocialAuthController` or `Vendor/PasswordResetService` — both route through their Repository.
- OTP comparison uses a constant-time function.
- `php artisan test Modules/Auth` exists and passes.
- No change to any already-working login/refresh/logout/profile/FCM-token/delete-account response shape or status for correctly-submitted requests.

## Tenant Isolation Rules

- Tenant Admin and Vendor Admin accounts are inherently scoped to their own record (looked up by credential, not by tenant_id in the request) — Auth does not resolve a tenant workspace itself (that's `X-Tenant-ID` handled downstream by Vendor/Tenant modules), so there is no tenant_id-from-request-body risk within Auth's own login/reset flows.
- No cross-tenant leakage risk was found in Auth's account lookup logic during this audit.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Admin / Tenant Admin / Vendor Admin / User | The four actor models Auth authenticates against (owned by their respective modules, not Auth itself) | Varies by actor module |
| OTP records (per-guard, e.g. `AdminOTP`) | One-time codes for password reset, owned by each actor's module | Varies by actor module |

## Reference Modules

- `Modules/Admin` — already-audited (`specs/025-admin-audit`) sibling whose `AdminOTP` model and lockout counters Auth consumes; its Repository pattern is the reference for REQ-026-005's fixes.
- All four guards' existing compliant Service/Repository pairs within `Modules/Auth` itself serve as the in-module pattern reference for the two non-compliant code paths.

## Documentation Sources

- `documentation/workflows/authentication.md` (documents the no-enumeration intent this audit enforces)
- `documentation/modules/auth.md`, `documentation/api-reference.md`, `documentation/business-rules.md`
- `documentation/ai-context.md`
- `.specify/memory/constitution.md`

## Edge Cases

- What happens to a customer already mid-lockout under the *old* no-lockout behavior when REQ-026-003 deploys? → Existing failed-attempt counters (if any are persisted for User) start being enforced going forward; no retroactive lockout is applied for attempts made before deployment.
- What happens if a legitimate user's IP is shared with an attacker hitting the new route-level rate limit? → Standard Laravel throttle behavior (per authenticated-identifier or per-IP, decided in `/speckit.plan`) — out of scope to redesign beyond adding the standard `throttle:` middleware.

## Assumptions

- REQ-026-004's rate limit uses Laravel's standard `throttle:<limit>,<minutes>` middleware (the project's existing primitive), not a custom rate-limiter.
- The informational gap about self-service endpoints lacking a resource-permission check is treated as correct-as-is (authentication alone, via `auth:<guard>`, is the appropriate check for "manage my own account" actions) — not a gap requiring a fix, since there's no separate "permission" concept for acting on one's own account.

## Dependencies

- **Requires**: Admin (025, already audited) — Auth consumes `AdminOTP`; TenantAdmin (028), User (029), Vendor (030) — Auth consumes each guard's account model, audited later in this same tier; sequencing note captured in backlog, not a hard blocker since Auth's own code is what's being fixed here, not the actor modules.
- **Enables**: Every guard-protected module downstream depends on Auth's login/lockout/enumeration behavior being correct and secure.

## Out of Scope

- No change to JWT token issuance/refresh/blacklist mechanics — confirmed already compliant.
- No redesign of the OTP delivery mechanism (queued Notifications) — only the comparison function (REQ-026-006).
- No change to `VerificationController`/`PhoneChangeController` — confirmed intentionally disabled stubs, not part of this audit.
- No removal of the dead `SendOtpCodeJob`/`OtpMail` classes — flagged for a separate cleanup, not bundled into this security-focused audit.
- No vendor-tenant-workspace resolution logic — that belongs to Vendor/Tenant modules, not Auth.

## Clarifications

### Session 2026-07-07

- Q: REQ-026-003 requires the Customer (`user-api`) guard to gain lockout parity with the other three guards, which currently use inconsistent thresholds (Admin/Vendor: 5 attempts, Tenant: 3 attempts). Should User adopt the stricter 3-attempt threshold, the looser 5-attempt threshold, or should all four guards be normalized to one shared threshold? → A: Normalize all four guards to the stricter 3-attempt threshold used by Tenant today. Rationale: Principle III (Convention Over Invention) favors one canonical value over three divergent ones; the stricter existing value requires no new business-rule invention (it's already live in production for Tenant), and a security control should default to the more protective option when no documented business reason favors the looser one. `documentation/business-rules.md` was checked and contains no guard-specific brute-force threshold requirement, so no existing rule is being overridden.
- Q: REQ-026-004's route-level throttle should key on what — per-IP, per-submitted-identity (email/phone), or both combined? → A: Per-IP via Laravel's default `throttle:<limit>,<minutes>` middleware (keys on IP + route by default when no custom resolver is supplied). Rationale: Convention Over Invention — this is Laravel's built-in default behavior requiring zero custom code, and per-identity throttling risks becoming itself an enumeration/DoS vector (an attacker could lock out a known victim's identity by deliberately tripping their per-identity limit). Per-IP is the standard first line of defense and composes correctly with the per-model lockout counters (REQ-026-003) that already key on identity.

## Notes

- Two genuine design decisions (lockout threshold normalization, throttle key) were resolved above using Convention Over Invention and standard security defaults, since no existing project documentation mandated a specific answer. All other requirements are fully determined by the existing code's already-inconsistent-with-itself behavior (e.g., three guards already do the enumeration-safe thing partially, one guard does the enumeration-unsafe thing).
