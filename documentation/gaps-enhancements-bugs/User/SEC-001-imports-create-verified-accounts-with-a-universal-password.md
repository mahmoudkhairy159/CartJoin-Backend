# [SEC] Imports create verified accounts with a universal password

**Module:** User
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** fixed (resolved differently than proposed)
**Confidence:** high

**Location(s):**
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:110-133`
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:455-465`
- `Modules/Auth/App/Services/User/AuthService.php:41-88`

**Related code:**
- `Modules/User/App/Jobs/ImportTenantUsersJob.php:36-57`
- `Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:25-28`

**Related documentation:**
- `documentation/workflows/user-management.md:45-60`
- `documentation/modules/user.md:316`

**Related specs:**
- `specs/029-user-audit/spec.md` — previously treated import as compliant and did not cover temporary-credential enforcement

## Description

When an import row omits `password`, the importer substitutes the same literal `password123` for every new customer. The row also defaults to active, is stamped `phone_verified_at = now()`, and receives only a passive `must_change_password = 1` marker. Customer login never checks that marker before issuing a JWT, so the predictable credential is immediately usable.

## Evidence

- Row normalization defaults `status` to `1` and accepts a nullable password.
- `createUser()` replaces an empty password with `password123`, marks the phone verified, and sets `must_change_password`.
- The model hashes the value, but hashing does not make a universally known source password safe.
- Auth validates blocked/deleted/active state and issues a JWT; no branch enforces `must_change_password`.

## Expected behavior

Bulk-created accounts receive an unguessable one-time activation credential or invitation, remain unable to authenticate until identity ownership is proven, and must complete a protected password-setup flow before receiving a normal session.

## Actual behavior

Anyone who knows an imported account's email/phone/username can try the documented universal password and obtain a customer JWT immediately.

## Why it matters

This is a direct account-takeover path for every import row whose operator leaves the optional password blank. The importer also labels the unproven phone as verified, expanding the compromised account's trusted identity state.

## Root cause

The import workflow treats a deterministic development-style fallback plus a non-enforced advisory flag as an onboarding mechanism.

## Reproduction / Failure scenario

1. A tenant admin imports a customer row with a unique phone and no password or status value.
2. The importer creates an active, phone-verified user whose password is `password123`.
3. An attacker submits that phone and `password123` to `/api/user/v1/auth/login`.
4. Auth does not require password setup or phone proof and returns a JWT.

## Suggested direction

Remove deterministic fallback credentials. Use an expiring invitation/activation token or a cryptographically random one-time secret delivered through a verified channel, keep the account unusable until activation, and enforce the password-setup state in Auth.

## Tests required

- Omitting an import password never creates an account authenticatable with a shared fallback.
- A pending activation or `must_change_password` account cannot receive a normal JWT.
- Imported phone ownership is not marked verified without proof.
- Invitation/activation tokens are random, expiring, one-use, and tenant-scoped.

## Affected modules

- Auth and TenantAdmin.

## Dependencies / Related findings

- [SEC-004](SEC-004-import-diagnostics-log-plaintext-passwords.md)
- [BUG-002](BUG-002-import-override-and-per-tenant-duplicates-are-rejected.md)

## Recommendation

Fix immediately — the current fallback is a production account-takeover credential.

## Acceptance criteria

- No deterministic password is assigned by import.
- Imported accounts cannot authenticate before protected activation/password setup.
- Phone verification is granted only after successful ownership proof.
- Auth enforces every onboarding restriction before issuing a JWT.

## Review status update

Fixed on 2026-08-14, resolved differently than proposed (per product decision: forced password-setup on first login, not a new invitation/email infrastructure). `ProcessesUserImportRows::createUser()` (`Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php`) no longer substitutes `password123`: an omitted password is replaced with `Str::random(32)`, `must_change_password` is always set to `1` for such rows, and the row is never auto-stamped `phone_verified_at` anymore. `Modules\Auth\App\Services\User\AuthService::login()` now enforces `must_change_password` — a matching account authenticates its password but is logged out and rejected with a distinct `428 password_setup_required` response instead of receiving a JWT; the customer must complete the existing OTP-based forgot-password flow (`PasswordResetService::resetPassword()`), which already clears `must_change_password` via `UserRepository::updatePassword()`. No new invitation/email delivery subsystem was built.
