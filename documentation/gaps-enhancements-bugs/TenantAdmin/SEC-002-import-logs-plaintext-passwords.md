# [SEC] Tenant-admin import logs plaintext row passwords

**Module:** TenantAdmin
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php:394-420`
- `Modules/TenantAdmin/App/Jobs/ImportTenantScopedAdminsJob.php:42-54`

**Related code:**
- `app/Support/ImportPreviewResponse.php:14-55`

**Related documentation:**
- `documentation/business-requirements/tenant-owner.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md`

## Description

Failed import stats retain the complete normalized row, including its plaintext `password`. The row failure logger writes that data directly, the chunk logger writes the full stats array, and the job completion logger writes the full stats a third time. Unlike preview response normalization, none of these log paths calls the shared sensitive-row redactor.

## Evidence

- `logRowError()` stores `'data' => $data` in `stats.errors` and logs the same array.
- `logChunkStats()` logs all stats, including accumulated error rows.
- `ImportTenantScopedAdminsJob` logs `getStats()` after completion.
- The normalized data array contains the submitted plaintext password until model persistence hashes it.
- `ImportPreviewResponse` already defines password redaction, proving a compensating utility exists but is not used by queued logging.

## Expected behavior

Passwords and password confirmations are removed or irreversibly redacted before any error accumulator, application log, telemetry event, or returned payload is built.

## Actual behavior

Any row-level error after normalization can persist a staff password in multiple application log entries.

## Why it matters

Log readers, support tooling, backups, and log aggregation systems gain reusable staff credentials. Log retention also extends the exposure well beyond the import file's lifecycle.

## Root cause

Import diagnostics record whole normalized rows and reuse them as structured log context without applying the shared sensitive-key redactor at the earliest boundary.

## Reproduction / Failure scenario

1. Submit a row with a valid password but an invalid phone or foreign role.
2. Validation adds the entire normalized row to `stats.errors`.
3. Row, chunk, and completion log calls serialize the stats/data.
4. Inspect the application or aggregated logs and observe the plaintext password.

## Suggested direction

Redact sensitive fields before storing row data in stats, not only when formatting an API response. Log identifiers, row number, and validation codes instead of complete personal records.

## Tests required

- Failed-row logs never contain submitted passwords or confirmations.
- Chunk and completion logs remain redacted when stats include errors.
- Redaction covers nested/case-variant import headings if supported.
- Useful row number and validation diagnostics remain available.

## Affected modules

- Auth — the leaked value is a tenant-admin login credential.

## Dependencies / Related findings

- [SEC-001](SEC-001-import-creates-accounts-with-a-universal-password.md)

## Recommendation

Fix before production import use and rotate credentials for any rows whose historical failures may already have been logged.

## Acceptance criteria

- No import log or stats payload contains plaintext password material.
- Redaction occurs before stats are retained or passed to any logger.
- Tests inspect all three current logging paths.
- Operational guidance covers cleanup of already-retained sensitive logs.

## Review status update

Fixed on 2026-08-14. `ProcessesTenantAdminImportRows::validateRow()` and `logRowError()` both now call `App\Support\ImportPreviewResponse::redactSensitiveImportRow()` at the earliest point a row is captured into `stats.errors`, before any `Log::` call. Because `logChunkStats()` and `ImportTenantScopedAdminsJob`'s completion log both read from `$this->stats`/`getStats()` — which only ever holds the already-redacted rows — all three logging paths named in the finding are covered by the same fix. Operational cleanup of any already-retained plaintext-password log entries from before this fix is a manual follow-up outside the scope of a code change.

