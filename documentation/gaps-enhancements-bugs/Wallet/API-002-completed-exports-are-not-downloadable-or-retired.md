# [API] Completed exports are not downloadable or retired

**Module:** Wallet
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Services/WalletReportingService.php:215-233`
- `Modules/Wallet/App/Http/Controllers/Tenant/WalletReportingController.php:77-90`

**Related code:**
- `Modules/Wallet/App/Jobs/GenerateWalletExportJob.php:64-79`
- `Modules/Wallet/config/config.php:28-29`

**Related documentation:**
- `documentation/modules/wallet.md:280-288`

**Related specs:**
- `specs/061-wallet/spec.md:322-326`
- `specs/061-wallet/quickstart.md:203-209`

## Description

The advertised download endpoint returns the export database row, not file content or a protected temporary URL. Although exports receive an expiry timestamp, no cleanup removes expired files or rows.

## Evidence

`downloadExport()` returns `['export' => $export->toArray()]`. Generation stores a disk/path internally. `export_retention_days` sets `expires_at`, but bounded searches find no Wallet/shared cleanup consumer for those expired artifacts.

## Expected behavior

Authorized users should receive a tenant-protected, short-lived download response, and sensitive export artifacts should be deleted after retention expires.

## Actual behavior

Users cannot download through the API, while CSV files can persist indefinitely on storage.

## Why it matters

The feature is unusable as documented and retains sensitive account/ledger data beyond its declared lifecycle.

## Root cause

Export metadata persistence was completed without the delivery and retention stages of the artifact lifecycle.

## Reproduction / Failure scenario

1. Complete a Wallet export.
2. Call the download endpoint.
3. Receive JSON metadata rather than the file.
4. Advance past `expires_at` and run scheduled work.
5. The storage artifact remains.

## Suggested direction

Return a streamed file or short-lived signed URL after rechecking tenant/permission/status/expiry. Schedule idempotent storage and metadata cleanup with audit evidence.

## Tests required

- Completed export downloads only for its tenant and authorized actor.
- Expired/failed/processing exports cannot download.
- Signed links expire and do not expose raw internal paths.
- Cleanup removes file and records durable outcome idempotently.

## Affected modules

- Storage, TenantAdmin, and AuditLog.

## Dependencies / Related findings

- `BUG-007-export-retries-cannot-recover-processing-jobs.md`
- `AUDIT-001-privileged-reads-exports-and-denials-are-not-audited.md`

## Recommendation

Complete the export lifecycle before presenting the endpoint as a download API.

## Acceptance criteria

- Authorized completed exports are retrievable without exposing storage internals.
- Expiry is enforced at access time.
- Expired artifacts and metadata are retired according to policy.
