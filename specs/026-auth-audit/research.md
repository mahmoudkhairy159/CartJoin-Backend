# Phase 0 Research: Auth Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: Remove the `DB::table()->exists()` pre-check from Admin/Tenant/Vendor login Form Requests

- **Rationale**: The pre-check both leaks account existence (a distinct 422 for "no such account" vs. the generic auth failure for "wrong password") and bypasses the Repository layer by querying the table directly from the Form Request. Removing it and letting the existing `AuthService`/Repository login flow produce one generic failure response for both cases closes both the security gap and the layering violation in one change.
- **Alternatives considered**: Keep the pre-check but make its error message generic (rejected — the *status code and validation-error shape* would still differ from the Service-layer auth failure, still enumerable by response shape even with an identical message).

## Decision: Normalize lockout to 3 attempts for all four guards

- Per Clarifications: adopt Tenant's existing 3-attempt threshold everywhere, since no documented business rule specifies otherwise and the stricter value requires no new invention (Principle III).
- **Verified**: `User.login_attempts` column already exists (`Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:39`), confirming REQ-026-003 needs no migration — only Service-layer logic to check-and-block using the existing counter.

## Decision: Route-level `throttle:` middleware, keyed per-IP (Laravel default)

- Per Clarifications: use Laravel's built-in `throttle:<limit>,<minutes>` middleware with its default IP+route keying, applied to login/OTP-verify/forgot-password/resend-OTP routes across all four route files.
- **Alternatives considered**: Custom per-identity throttling (rejected — creates a new enumeration/DoS vector where an attacker can lock out a known victim's identity; per-IP is the standard first line of defense per Convention Over Invention).

## Decision: Route `SocialAuthController::callback()` and `Vendor/PasswordResetService::resetPassword()` through their Repository

- **Rationale**: Both currently touch the model layer directly (`User::` queries in the controller; `forceFill()->save()` in the service) instead of going through the module's Repository, inconsistent with every other compliant Auth code path in the same module. Mechanical fix — same outcome, correct layering.
- **Alternatives considered**: None — this is a direct within-module consistency fix, not a design decision.

## Decision: `hash_equals()` for OTP comparison

- **Rationale**: `hash_equals()` is PHP's built-in constant-time string comparison function, purpose-built to prevent timing side-channel attacks on secret comparison (OTP codes). Standard library function, zero new dependency.
- **Alternatives considered**: None — direct security best-practice substitution.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`VerificationController`/`PhoneChangeController` hardcoded to 404`** — confirmed intentionally disabled stub endpoints, not a bug; out of scope.
- **No permission-middleware on self-service endpoints** (logout, profile, change-password) — confirmed correct: these act on the caller's own account via `auth:<guard>` only, no separate resource-permission concept applies.
- **Dead code `SendOtpCodeJob`/`OtpMail`** — confirmed unreferenced (actual OTP dispatch uses queued Notifications); flagged for a separate cleanup task, not a security or compliance gap requiring remediation in this plan.
- **JWT issuance/refresh/blacklist mechanics** — confirmed already compliant and untouched by any requirement in this plan.
