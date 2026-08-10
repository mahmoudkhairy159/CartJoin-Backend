# [PERF] Exports and import previews run synchronously

**Module:** VendorAdmin
**Category:** perf
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:239-257`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:297-318`

**Related code:**
- `Modules/VendorAdmin/App/Http/Controllers/Admin/VendorAdminController.php:196-215`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:192-230`
- `Modules/VendorAdmin/App/Exports/VendorAdminsExport.php`
- `Modules/VendorAdmin/App/Imports/VendorAdminsImportPreview.php`

**Related documentation:**
- `documentation/ai-context.md`
- `documentation/planning/10-events-jobs-queues.md`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Staff export returns `Excel::download()` from the API request, while validation preview calls `Excel::import()` synchronously. Both Admin and Vendor surfaces expose these blocking service methods even though project rules assign exports/imports to named queues.

## Evidence

- Export counts records, constructs the workbook exporter, and generates the XLSX inline.
- Preview uploads the file, parses it inline, builds statistics, and deletes it before returning.
- Controller actions call these service methods directly and wait for their results.
- Chunk reading limits batch size but does not move work off the HTTP worker.

## Expected behavior

APIs enqueue work and return accepted job identifiers; authorized callers poll status and retrieve expiring private artifacts/results after background completion.

## Actual behavior

HTTP/Octane workers remain occupied for full spreadsheet generation and parsing.

## Why it matters

Large staff datasets or uploads can exhaust worker time/memory and degrade unrelated platform/vendor traffic.

## Root cause

Spreadsheet chunking was implemented without asynchronous request orchestration.

## Reproduction / Failure scenario

1. Populate many vendor staff rows or upload a near-limit spreadsheet.
2. Call export or validate-import.
3. Observe the request remain open while the workbook is generated or parsed.
4. Repeat concurrently and observe worker pressure/timeouts.

## Suggested direction

Queue exports on `exports` and previews on `imports`, persist actor/vendor/workspace-aware job status, and protect result access with authorization and expiry.

## Tests required

- API returns promptly with a job ID.
- Jobs use the correct named queues.
- Vendor results remain scoped to the initiating vendor/workspace.
- Failure, expiry, download authorization, and cleanup are deterministic.

## Affected modules

- Notification — can deliver terminal status.

## Dependencies / Related findings

- [BUG-001](BUG-001-import-job-completes-before-queued-chunks.md)

## Recommendation

Adopt a shared asynchronous import/export contract before increasing dataset or upload limits.

## Acceptance criteria

- No full staff export or preview runs on an HTTP worker.
- Export/preview jobs use `exports`/`imports`.
- Status and results enforce actor/vendor/workspace authorization.

