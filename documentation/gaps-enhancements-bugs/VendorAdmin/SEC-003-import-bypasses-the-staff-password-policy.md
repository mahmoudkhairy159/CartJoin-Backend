# [SEC] Import bypasses the staff password policy

**Module:** VendorAdmin
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:160-178`
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:203-215`

**Related code:**
- `Modules/VendorAdmin/App/Http/Requests/Vendor/VendorAdmin/StoreVendorAdminRequest.php:29-37`
- `Modules/VendorAdmin/App/Http/Requests/Admin/VendorAdmin/StoreVendorAdminRequest.php:22-30`
- `Modules/VendorAdmin/App/Models/VendorAdmin.php:63-66`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:104-120`
- `documentation/ai-context.md`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Direct staff creation requires at least one lowercase letter, uppercase letter, digit, and special character. Import creation requires only a string of eight characters, then creates the active account with that password. Model hashing preserves the weak plaintext as the valid credential; it does not enforce complexity.

## Evidence

- Both Admin and Vendor Store requests share the strong complexity regex.
- Import rules for a new account use only `required|string|min:8`.
- The importer creates the account directly through the model, bypassing FormRequests.
- Imported rows can default active and are immediately usable through normal Auth login.

## Expected behavior

All provisioning paths enforce one centralized password policy or use an inactive, single-use invitation workflow where the recipient chooses a compliant password.

## Actual behavior

Passwords such as `password` pass import validation even though the same value is rejected by both staff creation APIs.

## Why it matters

Bulk provisioning silently weakens vendor staff authentication and creates accounts vulnerable to guessing and credential stuffing.

## Root cause

Password policy is duplicated in FormRequests and was incompletely reimplemented in the importer.

## Reproduction / Failure scenario

1. Submit direct staff creation with password `password`; validation rejects it.
2. Put the same new account/password in an import spreadsheet.
3. Import validation accepts the eight-character value and creates the active account.
4. Authenticate successfully with that weak password.

## Suggested direction

Centralize password rules in a reusable rule/policy consumed by APIs, imports, resets, and invitations. Prefer invitation-based activation so managers never handle staff passwords.

## Tests required

- Every weak password rejected by direct CRUD is also rejected by import.
- Valid policy-compliant passwords succeed consistently.
- Imported inactive/invited accounts cannot authenticate before activation.
- Policy changes affect all provisioning and reset paths together.

## Affected modules

- Auth — accepts the imported credential at login.

## Dependencies / Related findings

- [SEC-002](SEC-002-import-errors-log-plaintext-passwords.md)
- [GAP-001](GAP-001-vendor-team-invitation-flow-is-not-implemented.md)

## Recommendation

Route all staff provisioning through one password/activation policy before restoring import availability.

## Acceptance criteria

- API, import, reset, and invitation paths share one password policy.
- Import cannot create an immediately active weak-password account.
- Regression tests cover representative missing character classes and valid credentials.

## Resolution

Added `Modules/VendorAdmin/App/Support/VendorAdminPasswordRules.php` (the
same 8-char min / mixed-case / digit / special-character policy) and made
every credential-write path consume it: both Admin and Vendor Store/Update
FormRequests, the importer (`ProcessesVendorAdminImportRows::buildValidationRules()`
now requires the full policy for new rows, not `min:8`), and the new GAP-001
invitation-acceptance request. Bulk provisioning can no longer create an
immediately-active weak-password account.

