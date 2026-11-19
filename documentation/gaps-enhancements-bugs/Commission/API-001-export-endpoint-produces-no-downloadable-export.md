# [API] Export endpoint produces no downloadable export

**Module:** Commission
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** resolved in the commission P1 implementation
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Http/Controllers/Tenant/CommissionController.php:126-147`
- `Modules/Commission/App/Jobs/ExportVendorStatementJob.php:36-56`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:73-75`
- `documentation/modules/commission.md:118-123`

**Related specs:**
- `specs/057-commission/spec.md:215-217`

## Description

The endpoint returns 202 and queues an export job, but the job only materializes the statement in memory and logs a row count.

## Evidence

No file, export record, notification, download token, failure state, or retention cleanup is created. The job comment explicitly describes artifact delivery as future work.

## Expected behavior

An accepted export request leads to a retrievable tenant-scoped artifact with status, authorization, expiry, and failure handling.

## Actual behavior

Clients receive success but can never obtain the export.

## Resolution

The Commission CSV uses a durable queued job with a private download, current
permission and workspace checks, expiry, and maintenance recovery. The current
contract covers the Admin, Tenant and Vendor APIs.
[Finance statement API contract](../../modules/settlement-payout.md#private-finance-statement-downloads)

## Why it matters

Finance users cannot reconcile or share statements, and the API makes a false completion promise.

## Root cause

The queued query was mistaken for an end-to-end export workflow.

## Suggested direction

Use the project export pattern: persist request/filter snapshot, generate a bounded CSV/XLSX artifact on `exports`, notify the actor, authorize download, and retire expired files.

## Tests required

- Queued lifecycle through completed/failed states.
- Tenant/vendor authorization on status and download.
- Filter fidelity, CSV safety, retry idempotency, and expiry cleanup.

## Affected modules

- Notification, Core storage, Vendor, and Reports.

## Dependencies / Related findings

- `DOC-001-commission-api-status-postman-and-task-records-are-stale.md`

## Recommendation

Return a real export resource or remove the endpoint until delivery exists.

## Acceptance criteria

- Every 202 response includes a trackable export identifier.
- Completed exports are downloadable only within scope and retention policy.
