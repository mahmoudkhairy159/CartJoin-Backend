# [SEC] Import diagnostics log plaintext passwords

**Module:** Admin
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:88-103`
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:227-233`
- `Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:309-336`

**Related code:**
- `Modules/Admin/App/Jobs/ImportAdminsJob.php:80-103`

**Related documentation:**
- `documentation/business-requirements/platform-admin.md:109-117`
- `documentation/modules/admin.md:248-253`

**Related specs:**
- `specs/025-admin-audit/spec.md` — changed password generation but did not cover diagnostic confidentiality

## Description

Import normalization retains each supplied password in the row data. Validation and processing failures embed that full data array into `stats.errors`; chunk logging writes all stats, row-error logging writes the row directly, and the outer job logs error details. Response sanitization elsewhere does not redact these application logs.

## Evidence

- `normalizeRowData()` copies the raw password into `data.password`.
- Validation failures store the complete normalized data structure.
- Exception failures log the complete row under `data`.
- Each non-preview chunk logs the accumulated stats, including error-row data.
- The job logs sliced error details and validation exception content.

## Expected behavior

Passwords and equivalent secrets are discarded or replaced with fixed redaction markers before any error, statistic, event, telemetry, or log structure is built.

## Actual behavior

A malformed row with a supplied password can persist that plaintext secret in normal application log storage and downstream log aggregation.

## Why it matters

Log readers and observability systems gain reusable credentials for privileged platform identities. Retention, backup, and aggregation multiply the exposure beyond the short import request.

## Root cause

The importer reuses business input arrays as diagnostic payloads and redacts only the client response boundary, not the data before logging.

## Reproduction / Failure scenario

1. Import a row with a valid privileged-account password but an invalid phone.
2. Validation stores the whole normalized row in `stats.errors`.
3. Chunk/job logging serializes the stats.
4. Read the application log and observe the plaintext password.

## Suggested direction

Create a single secret-aware diagnostic projection before collecting errors. Allowlist safe identifiers and field names; never retain field values for `password`, tokens, OTPs, or other credentials.

## Tests required

- Validation, exception, chunk, job-success, and permanent-failure logs contain no supplied password.
- Redaction occurs before stats are stored, not only when shaping the HTTP response.
- Safe row/field identifiers remain sufficient for operator diagnosis.

## Affected modules

- Audit/observability infrastructure.

## Dependencies / Related findings

- [SEC-005](SEC-005-imports-bypass-the-admin-password-policy.md)

## Recommendation

Fix before production — privileged credentials must never enter retained diagnostics.

## Acceptance criteria

- No Admin import path stores or logs plaintext credentials.
- Structured logging tests inspect the complete context recursively for secret values.
- Existing logs are reviewed for exposure and handled under the project's incident/retention policy.
