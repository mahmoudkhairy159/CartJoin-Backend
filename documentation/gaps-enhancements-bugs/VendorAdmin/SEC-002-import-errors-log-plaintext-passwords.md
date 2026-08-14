# [SEC] Import errors log plaintext passwords

**Module:** VendorAdmin
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:138-154`
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:239-266`
- `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php:79-102`

**Related code:**
- `app/Support/ImportPreviewResponse.php:31-62`
- `app/Support/ImportPreviewResponse.php:70-78`

**Related documentation:**
- `.specify/memory/constitution.md`
- `documentation/ai-context.md`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Import rows retain the normalized plaintext password inside error statistics. Row exceptions log the full data array, chunk summaries log the full statistics object, and the outer job logs statistics/errors. The API preview helper redacts or omits sensitive row data, but that protection is not used for logs.

## Evidence

- Normalized row data contains `password`.
- Validation failures append the full data array to `stats.errors`.
- Exception handling writes the full row data to warning logs.
- Chunk and job logging serializes statistics containing those error entries.
- `ImportPreviewResponse` has an explicit redaction helper, demonstrating the sensitive-key policy, but logging bypasses it.

## Expected behavior

Passwords and confirmations are removed or irreversibly redacted before data enters any error, metric, event, log, or job-status payload.

## Actual behavior

Malformed spreadsheet rows can copy staff plaintext passwords into centralized logs and their backups/exports.

## Why it matters

Log readers and log-system compromises can expose valid vendor staff credentials, enabling account takeover across approved marketplaces.

## Root cause

Import diagnostics reuse the full normalized row rather than a centralized sanitized representation.

## Reproduction / Failure scenario

1. Import a row with a valid password but an invalid vendor, email, or status.
2. Validation stores the row, including password, in the error statistics.
3. Chunk/job logging serializes those statistics.
4. Search application logs for the submitted password and observe it in plaintext.

## Suggested direction

Redact at the earliest boundary with one shared sanitizer used by preview, row errors, chunk stats, and terminal job logging. Prefer allowlisted diagnostic fields and never carry credentials into stats.

## Tests required

- Validation, exception, chunk, and terminal job logs never contain submitted passwords.
- Redaction covers alternate casing/heading normalization and password confirmation.
- Useful row/error metadata remains available without credential fields.

## Affected modules

- None; centralized logging infrastructure receives the leaked values.

## Dependencies / Related findings

- [SEC-003](SEC-003-import-bypasses-the-staff-password-policy.md)

## Recommendation

Remove credential data from import diagnostics before enabling staff imports in any environment with centralized logging.

## Acceptance criteria

- No import diagnostic structure stores raw password values.
- All log paths use a tested centralized sanitizer or allowlist.
- A regression search over captured logs finds no submitted secret.

## Resolution

`Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php`
now redacts every captured row via the shared
`App\Support\ImportPreviewResponse::redactSensitiveImportRow()` sanitizer at
the two points row data enters `stats.errors` (`validateRow()` and
`logRowError()`) — before it can reach chunk/job logging or the preview
response. `stats` (already redacted) is what both the outer
`ImportVendorAdminsJob` and the new vendor-scoped
`ImportVendorScopedAdminsJob` log on completion.

