# [BUG] Exports ignore filters, truncate silently, and can corrupt CSV

**Module:** Wallet
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Jobs/GenerateWalletExportJob.php:89-164`

**Related code:**
- `Modules/Wallet/App/Services/WalletReportingService.php:196-212`
- `Modules/Wallet/App/Http/Controllers/Tenant/WalletReportingController.php:62-74`

**Related documentation:**
- `documentation/modules/wallet.md:280-288`

**Related specs:**
- `specs/061-wallet/spec.md:322-326`
- `specs/061-wallet/quickstart.md:203-209`

## Description

The export job never applies the stored filter snapshot, silently stops at a global row limit while marking completion, and returns early from formula neutralization before CSV escaping.

## Evidence

`collectRows()` selects all tenant ledger/accounts rows and never reads `filter_snapshot`. It stops when `export_row_limit` is reached without recording truncation. `neutralize()` prefixes formula-leading values and returns before escaping commas, quotes, or newlines; a value such as `=SUM(1,2)` splits columns.

## Expected behavior

Exports must honor a whitelisted request, disclose or paginate bounded output, and emit valid formula-safe CSV.

## Actual behavior

The file can contain a broader and incomplete dataset than requested and may be structurally invalid.

## Why it matters

Finance users can disclose unintended records, omit material rows without warning, or import corrupted evidence into spreadsheets and downstream tools.

## Root cause

Request metadata, query construction, bounding, and CSV serialization were implemented independently without an end-to-end export contract.

## Reproduction / Failure scenario

1. Request a date/status-filtered ledger export.
2. Ensure tenant data exceeds the row limit and includes description `=SUM(1,2)`.
3. Generate the export.
4. It contains earliest unfiltered rows, reports completed, and the formula-leading cell creates extra CSV columns.

## Suggested direction

Validate a typed filter DTO, apply every accepted filter, use streaming/pagination with explicit completeness metadata, and serialize using a standards-compliant CSV writer after formula neutralization.

## Tests required

- Every accepted filter changes the exported dataset correctly.
- Unknown filters are rejected with the standard 422 envelope.
- Row limits produce explicit partial/failed status or multi-part output.
- Formula-leading values containing commas/quotes/newlines remain one safe cell.

## Affected modules

- Reports and storage/export consumers.

## Dependencies / Related findings

- `API-002-completed-exports-are-not-downloadable-or-retired.md`
- `BUG-007-export-retries-cannot-recover-processing-jobs.md`

## Recommendation

Replace the ad-hoc array/CSV path with a typed, streamed export pipeline.

## Acceptance criteria

- Output exactly matches the validated filter snapshot.
- Completeness/truncation is explicit and machine-readable.
- Every cell is valid CSV and safe from spreadsheet formula execution.
