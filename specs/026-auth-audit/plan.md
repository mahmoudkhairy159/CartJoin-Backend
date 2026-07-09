# Implementation Plan: Auth Module — Compliance Audit

**Branch**: `026-auth-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/026-auth-audit/spec.md`

## Summary

Auth serves login/logout/refresh/forgot-password/OTP-reset/change-password/profile flows across all four JWT guards with mostly-compliant Controller→Service→Repository layering. This plan closes an account-enumeration bug present in three guards' login Form Requests and in forgot-password, normalizes brute-force lockout to 3 attempts across all four guards (closing the gap where Customer had none), adds route-level `throttle:` middleware to every brute-forceable endpoint, routes two layer-bypassing code paths through their Repository, switches OTP comparison to constant-time, and establishes a baseline test suite. No new entities, no migrations, no change to JWT issuance/refresh/blacklist mechanics.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `php-open-source-saver/jwt-auth`, Laravel's built-in `throttle` route middleware (no new dependency), Laravel Notifications (existing OTP delivery).

**Storage**: MySQL/MariaDB via existing Admin/TenantAdmin/VendorAdmin/User + their OTP tables — no schema change; User's failed-attempt counter column already exists (confirmed during audit), so no migration needed for lockout normalization.

**Testing**: PHPUnit feature tests under `Modules/Auth/tests/Feature`, registered in `phpunit.xml`; includes enumeration-parity assertions (identical response for wrong-password vs. nonexistent-identity), lockout-threshold assertions, and `429` rate-limit assertions.

**Target Platform**: Existing Laravel API, all four guards + their route files.

**Project Type**: Web service module (`Modules/Auth`), cross-cutting across 4 guards.

**Performance Goals**: No performance targets change; this is a security/consistency/coverage plan.

**Constraints**: Zero behavior regression for correctly-submitted login/refresh/logout/profile/FCM-token/delete-account/social-login flows; the enumeration fix must not change the *valid*-credential success path at all, only the *shape of failure responses*.

**Scale/Scope**: Single module, 7 requirements (1 Critical, 3 High, 2 Medium, 1 High-coverage), spans all 4 guards' route/controller/service files within `Modules/Auth`.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — N/A/PASS. Auth's login/reset flows key on credential lookup, not tenant_id; no tenant-scoping logic is touched by this plan.
- **Principle II (Module-First Architecture)** — This is the principle REQ-026-001 and REQ-026-005 bring fully into compliance: three login Form Requests currently run raw `DB::table()->exists()` queries bypassing the Repository entirely, and two Service methods bypass the Repository via direct model calls. **Without REQ-026-001/005, Controller/Request-layer code continues querying the database directly, violating the mandatory Controller→Service→Repository flow** — treated as mandatory in Phase 2 tasks.
- **Principle III (Convention Over Invention)** — PASS. REQ-026-003's threshold normalization and REQ-026-004's throttle keying both explicitly chose the existing/built-in convention over a new invented one (see Clarifications).
- **Principle IV (Layered Guards and RBAC)** — PASS, with one informational note: self-service endpoints (logout/profile/change-password) correctly use `auth:<guard>` only, no separate permission key needed since these act on the caller's own account, not a permission-gated resource.
- **Principle V (Migration Discipline)** — N/A, no migrations (User's `login_attempts` column already exists, confirmed during research).
- **Principle VI (API Surface Consistency)** — PASS. No route/name changes; only added `throttle:` middleware entries on existing routes.
- **Principle VII (Observability and Testability)** — This is the principle REQ-026-007 brings into compliance: zero existing coverage. REQ-026-007 adds the baseline suite; not optional given Auth is the platform's primary security surface.

No violations requiring Complexity Tracking justification — REQ-026-001, 005, and 007 directly resolve the real gate concerns.

## Project Structure

### Documentation (this feature)

```text
specs/026-auth-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Auth/
├── App/
│   ├── Http/
│   │   ├── Requests/{Admin,Tenant,Vendor}/*LoginRequest.php   # MODIFIED — remove DB::table()->exists() pre-check (REQ-026-001)
│   │   └── Controllers/User/SocialAuthController.php          # MODIFIED — route through Repository (REQ-026-005)
│   ├── Services/
│   │   ├── Admin/PasswordResetService.php                     # MODIFIED — generic response for unknown identity (REQ-026-002)
│   │   ├── User/AuthService.php                                # MODIFIED — add lockout at 3 attempts (REQ-026-003)
│   │   ├── {Admin,Vendor}/AuthService.php                      # MODIFIED — normalize lockout threshold to 3 (REQ-026-003)
│   │   └── Vendor/PasswordResetService.php                     # MODIFIED — route through Repository (REQ-026-005)
│   ├── Traits/OtpDispatchTrait.php                              # MODIFIED — hash_equals() instead of == (REQ-026-006)
│   └── routes/{admin-api,tenant-api,vendor-api,user-api}.php   # MODIFIED — add throttle: middleware to login/otp-verify/forgot-password/resend endpoints (REQ-026-004)
└── tests/Feature/                                                # NEW — per-guard AuthTest covering enumeration parity, lockout, rate-limit
```

**Structure Decision**: No structural change. All fixes are in-place modifications; no new classes except the test suite. `phpunit.xml` gains one new test suite entry for `Modules/Auth/tests`.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-026-001, 005, and 007 resolve the real gate concerns.*
