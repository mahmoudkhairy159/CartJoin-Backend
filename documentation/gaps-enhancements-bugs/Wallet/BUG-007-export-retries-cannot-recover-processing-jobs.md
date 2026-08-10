# [BUG] Export retries cannot recover processing jobs

**Module:** Wallet
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Jobs/GenerateWalletExportJob.php:42-86`

**Related code:**
- `Modules/Wallet/App/Services/WalletReportingService.php:196-212`

**Related documentation:**
- `documentation/modules/wallet.md:280-288`

**Related specs:**
- `specs/061-wallet/spec.md:322-326`
- `specs/061-wallet/quickstart.md:203-209`

## Description

The export job commits `PROCESSING` before generating/storing the file and treats `PROCESSING` as terminal on every later execution. A worker crash or timeout therefore makes queue retry a no-op.

## Evidence

The first transaction returns null when status is `PROCESSING`. File generation and storage occur afterward. Only caught exceptions set `FAILED`; process termination between status update and catch leaves the row permanently processing.

## Expected behavior

Retries must safely resume or reclaim stale processing leases and either complete exactly once or reach a visible failed state.

## Actual behavior

A crash, timeout, deployment termination, or storage/database split can strand an export forever with no recovery path.

## Why it matters

Finance users never receive requested evidence, while operators cannot distinguish active work from abandoned work.

## Root cause

`PROCESSING` is modeled as an irreversible status rather than a time-bounded ownership lease or resumable state.

## Reproduction / Failure scenario

1. Queue an export.
2. Let the job set `PROCESSING`.
3. Terminate the worker before the final update.
4. Retry the same job.
5. It returns immediately and the export remains processing forever.

## Suggested direction

Store attempt/lease identity and expiry, reclaim stale work, write to a deterministic temporary path, and finalize storage metadata transactionally/idempotently.

## Tests required

- Crash after PROCESSING is recoverable.
- Crash after file write but before DB completion is recoverable without duplicate exposure.
- Concurrent duplicate jobs have one owner.
- Exhausted retries mark a visible failed state.

## Affected modules

- Queue operations and storage.

## Dependencies / Related findings

- `API-002-completed-exports-are-not-downloadable-or-retired.md`

## Recommendation

Use a recoverable export state machine before treating exports as operationally available.

## Acceptance criteria

- No export can remain PROCESSING indefinitely.
- Duplicate/retried jobs produce at most one completed artifact.
- Operators can observe attempts, lease age, terminal failure, and retry outcome.
