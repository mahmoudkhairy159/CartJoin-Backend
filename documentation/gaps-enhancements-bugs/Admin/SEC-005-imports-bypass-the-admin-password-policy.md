# [SEC] Imports bypass the Admin password policy

**Module:** Admin
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:199-213`
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:274-306`

**Related code:**
- `Modules/Admin/App/Http/Requests/Admin/StoreAdminRequest.php:29-35`
- `Modules/Admin/App/Http/Requests/Admin/UpdateAdminRequest.php:34-39`
- `Modules/Admin/App/Models/Admin.php:105-108`

**Related documentation:**
- `documentation/modules/admin.md:218-221`
- `documentation/business-requirements/platform-admin.md:109-117`

**Related specs:**
- `specs/025-admin-audit/spec.md` — replaced one predictable fallback but did not align supplied-password validation

## Description

Interactive Admin create/update requires upper- and lowercase letters, a digit, and a special character. The importer validates a supplied password only as an 8–256 character string. It then uses that value for new accounts and for existing-account resets unless it exactly matches one of five hardcoded weak defaults.

## Evidence

- Both FormRequests enforce the strong-password regex.
- Import validation has no composition rule or uncompromised-password check.
- New rows persist any non-empty imported password.
- Existing rows update the password for arbitrary values such as `aaaaaaaa`; the denylist catches only five literals.
- The model hashes weak input but does not enforce strength.

## Expected behavior

Every account-provisioning and credential-reset path uses one central Admin password policy, with equivalent validation regardless of HTTP form, import, command, or reset surface.

## Actual behavior

An operator can create or reset a privileged Admin account to a password rejected by the normal APIs.

## Why it matters

Bulk workflows can silently weaken platform administrator credentials and bypass controls that API clients and reviewers assume are universal.

## Root cause

Password rules are duplicated, and the import path substitutes a small denylist for the canonical composition policy.

## Reproduction / Failure scenario

1. Prepare a valid Admin import row with password `aaaaaaaa`.
2. The import's `min:8` rule accepts it.
3. The denylist does not match it, so create/update persists the credential.
4. The same password is rejected by `StoreAdminRequest` and `UpdateAdminRequest`.

## Suggested direction

Extract a reusable Admin password rule/policy and invoke it from create, update, import, password reset, and bootstrap flows. Treat bulk credential reset as a separately authorized security action.

## Tests required

- Every weak password rejected interactively is also rejected by import.
- Valid strong passwords behave consistently across create, update, import, and reset.
- Import cannot reset an existing target's password without the dedicated capability.

## Affected modules

- Auth.

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)
- [SEC-004](SEC-004-import-diagnostics-log-plaintext-passwords.md)

## Recommendation

Fix before production — privileged credential policy must not depend on the ingestion surface.

## Acceptance criteria

- One canonical policy governs every Admin password write.
- Import rejects noncompliant supplied credentials without logging them.
- Existing-account credential changes are independently authorized and audited.
