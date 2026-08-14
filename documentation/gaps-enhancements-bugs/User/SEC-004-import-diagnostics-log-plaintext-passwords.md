# [SEC] Import diagnostics log plaintext passwords

**Module:** User
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:110-133`
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:329-347`
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:479-506`
- `Modules/User/App/Jobs/ImportTenantUsersJob.php:42-54`

**Related code:**
- `app/Support/ImportPreviewResponse.php:13-79`

**Related documentation:**
- `documentation/workflows/user-management.md:45-60`
- `documentation/architecture.md:302-310`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

The importer keeps the raw spreadsheet password in normalized row data. Validation failures and caught exceptions append that data to `stats.errors`; row-warning and chunk/completion logs then serialize the data or full stats without redaction. The preview API has a redaction helper, but background logging bypasses it.

## Evidence

- `normalizeRowData()` places the plaintext `password` in `$data`.
- Both validator and in-file-duplicate errors retain the complete `$data` array.
- `logRowError()` writes complete row data to the log.
- `logChunkStats()` and the job completion log serialize stats containing failed-row data.
- `ImportPreviewResponse` knows password keys are sensitive, demonstrating that only response formatting—not logs—redacts them.

## Expected behavior

Passwords and equivalent credentials are discarded or redacted before entering diagnostics, logs, exception context, job metadata, monitoring, or preview payloads.

## Actual behavior

Any row that fails validation or processing can place its spreadsheet password into central application logs and downstream log storage.

## Why it matters

Operators, log processors, support exports, and attackers with observability access can recover customer passwords. Users commonly reuse passwords, so impact can extend beyond the imported account.

## Root cause

The importer's stats structure doubles as both processing state and log payload without a sensitive-field boundary.

## Reproduction / Failure scenario

1. Import a row containing a valid-looking password but an invalid email or duplicate username.
2. Validation stores the entire normalized row under `stats.errors`.
3. The chunk and job completion logs serialize that stats array.
4. Search the application log for the row; the plaintext password is present.

## Suggested direction

Redact sensitive fields at the earliest normalization/diagnostic boundary, keep credentials out of stats entirely, and use a safe structured logger allowlist. Review and purge existing retained logs under the incident/retention policy.

## Tests required

- Validation, duplicate, exception, chunk, completion, and permanent-failure logs never contain passwords.
- Preview responses remain redacted even when row data is requested.
- Safe diagnostics retain row number and non-sensitive validation errors.
- A regression test scans captured log context recursively for sensitive keys/values.

## Affected modules

- Auth and the platform logging/observability stack.

## Dependencies / Related findings

- [SEC-001](SEC-001-imports-create-verified-accounts-with-a-universal-password.md)

## Recommendation

Fix before production — plaintext passwords in logs are a credential disclosure and incident-response concern.

## Acceptance criteria

- No import log or stats payload contains password material.
- Redaction is centralized and recursive.
- Existing sensitive logs have a documented remediation decision.
- Tests cover every failure/logging path.

## Review status update

Fixed on 2026-08-14. `ProcessesUserImportRows` (`Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php`) now routes every failure path — validation failures, in-file duplicates, and caught-exception rows — through `recordRowFailure()` / `logRowError()`, both of which call a new recursive `redactSensitiveData()` helper before the row data enters `stats.errors` or `Log::warning()`. `logChunkStats()`/the job completion log serialize `$this->stats`, which is now safe because every entry inside `stats.errors` was already redacted at the point it was recorded. **Not covered:** existing already-written log entries from before this fix have no documented purge/remediation — that is an operational follow-up (log retention policy), not a code change.
