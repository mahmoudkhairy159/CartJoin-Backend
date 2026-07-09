# Phase 1 Data Model: Auth Module — Compliance Audit

No new entities, no migrations. Documented for completeness.

## Existing Entities Touched (unchanged schema)

| Entity | Table | Relevant Fields | Owning Module |
|--------|-------|-----------------|----------------|
| Admin | `admins` | login_attempts, blocked | Admin |
| TenantAdmin | tenant admins table | login_attempts equivalent | TenantAdmin |
| VendorAdmin | vendor admins table | login_attempts equivalent | VendorAdmin |
| User | `users` | `login_attempts` (confirmed existing, `2024_08_11_090034_create_users_table.php:39`) | User |

## Code-Level Changes (not schema)

| Class | Before | After |
|---|---|---|
| `AdminLoginRequest`, `TenantAdminLoginRequest`, `VendorAdminLoginRequest` | `DB::table()->exists()` pre-check returns distinct 422 for unknown identity | Pre-check removed; login attempt proceeds to Service, which returns one generic failure response regardless of cause |
| `Admin/PasswordResetService::forgotPassword()` (and Tenant/Vendor/User equivalents) | Returns 404 for unknown identity | Returns the same generic "if this account exists..." response/status for known and unknown identities |
| `{Admin,Vendor}/AuthService::handleFailedLogin()` | Locks after 5 attempts | Locks after 3 attempts |
| `User/AuthService::handleFailedLogin()` | Increments counter only, never locks | Locks after 3 attempts, using existing `login_attempts` column |
| `SocialAuthController::callback()` | Queries/creates `User` model directly | Resolves/creates via `UserRepository` |
| `Vendor/PasswordResetService::resetPassword()` | `forceFill()->save()` directly on model | Update routed through Repository |
| `OtpDispatchTrait` | `$otp->code == $submitted` | `hash_equals($otp->code, $submitted)` |
| `routes/{admin-api,tenant-api,vendor-api,user-api}.php` | No `throttle:` middleware on login/otp-verify/forgot-password/resend | `throttle:<limit>,<minutes>` added to those route definitions |

## State Transitions

None new. Lockout is still a threshold-triggered state (unlocked → locked) on the existing `login_attempts` counter per guard; only the threshold value and User's participation in the state machine change.
