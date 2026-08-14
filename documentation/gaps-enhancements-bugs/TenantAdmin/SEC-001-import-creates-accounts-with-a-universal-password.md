# [SEC] Import creates active staff accounts with a universal password

**Module:** TenantAdmin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** fixed (resolved differently than proposed)
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php:247-261`
- `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php:345-353`

**Related code:**
- `Modules/TenantAdmin/App/Models/TenantAdmin.php:100-103`
- `Modules/Auth/App/Services/Tenant/AuthService.php:34-51`

**Related documentation:**
- `documentation/business-requirements/tenant-owner.md`
- `documentation/business-requirements/tenant-admin.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — reviewed import isolation but did not cover default credentials

## Description

The spreadsheet import permits a missing password, then creates every new row without one using the same hard-coded `Password1!`. New rows default to active and unblocked. The model hashes the value, but hashing does not make a public, shared credential unpredictable; the normal tenant-admin login accepts that credential and issues a JWT.

## Evidence

- Import validation declares `password` nullable.
- `createTenantAdmin()` substitutes exactly `Password1!` when it is empty.
- Normalization defaults `is_active` to `1` and `blocked` to `0`.
- The model hashes assigned passwords, preserving the known plaintext as the valid credential.
- Auth resolves the imported account and calls the tenant JWT guard with the submitted password.

## Expected behavior

Every imported staff identity has an unpredictable activation path: require a strong supplied password, generate a cryptographically random one-time secret that must be rotated, or create the account inactive and send a single-use setup link.

## Actual behavior

Omitting the spreadsheet password provisions an immediately usable account with a repository-known universal password.

## Why it matters

Anyone who can identify an imported staff email or username can try the documented fallback and take over that staff account, inheriting its tenant role and operational permissions.

## Root cause

The importer treats password omission as convenience data and substitutes a deterministic production credential instead of using an activation workflow.

## Reproduction / Failure scenario

1. Import a new tenant-admin row with tenant, role, name, email, and phone but no password.
2. The row passes validation and is created active with a hash of `Password1!`.
3. Submit the imported identity and `Password1!` to `/api/tenant/v1/login`.
4. The tenant guard authenticates the account and returns a JWT.

## Suggested direction

Remove the fallback. Prefer inactive invitation-based provisioning with an expiring, single-use setup token and mandatory password creation. If direct password imports remain supported, make a strong password required and never generate a shared credential.

## Tests required

- A new row without a password cannot create an immediately login-capable account.
- Invitation/setup tokens are unique, expire, and cannot be reused.
- Imported accounts cannot authenticate before activation and can authenticate only after choosing a compliant password.
- Existing-row imports with an omitted password preserve the current hash.

## Affected modules

- Auth — consumes the imported credential through tenant-admin login.

## Dependencies / Related findings

- [SEC-002](SEC-002-import-logs-plaintext-passwords.md)

## Recommendation

Treat as a production blocker for tenant-admin imports because it enables direct staff-account takeover.

## Acceptance criteria

- No deterministic default password exists in the import path.
- Passwordless imported accounts are inactive until a secure one-time activation completes.
- Activation forces a compliant user-chosen password and invalidates its token.
- Regression tests prove the old universal credential cannot authenticate an imported account.

## Review status update

Fixed on 2026-08-14, resolved differently than proposed. `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php` no longer substitutes `Password1!`: `validateRow()` now makes `password` `required` (with a complexity `regex`) whenever the row is not updating an existing admin, and `createTenantAdmin()` relies on that guarantee instead of falling back to a deterministic credential. The full invitation/single-use-activation-link workflow suggested in "Suggested direction" was not built — every new imported row must instead carry its own strong, unique password up front. This closes the takeover vector (no more repository-known credential) without adding an activation subsystem.

