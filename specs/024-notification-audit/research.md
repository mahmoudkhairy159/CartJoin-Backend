# Phase 0 Research: Notification Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: Migrate `NotificationRepository` onto `CustomBaseRepository`, keep custom methods as additions

- **Rationale**: Constitution Principle II is NON-NEGOTIABLE; Governance explicitly states plans violating I/II/IV "are rejected," with no documented exception path. The repository's polymorphic user-targeting and pivot-table queries are implemented as extra public methods today (not overrides of anything Prettus provides) — extending `CustomBaseRepository` and keeping those methods as-is is a mechanical, low-risk change, not a rewrite of the targeting logic.
- **Alternatives considered**: Document a Complexity Tracking exception for this repository (rejected — Governance doesn't permit exceptions for I/II/IV; the table is explicitly "Fill ONLY if Constitution Check has violations that must be justified" for principles that *can* be justified, and I/II/IV aren't in that category per the "are rejected" language).

## Decision: Wrap broadcast DB writes in a transaction; dispatch jobs after commit

- **Rationale**: This is the standard Laravel pattern for combining transactional writes with queued side effects — dispatching inside an open transaction risks the queue worker picking up the job (and querying for the notification/pivot rows) before the transaction commits, especially with a fast in-memory queue driver or when `sync` is used in tests. Wrapping only the writes, then dispatching after `DB::transaction()` returns (or via `DB::afterCommit()`), gives atomicity for the data without that race.
- **Alternatives considered**: Wrap the entire loop including dispatch in the transaction (rejected — this is the exact anti-pattern the Clarifications question ruled out, given `sync` queue driver is used in the test environment per `phpunit.xml`, where dispatch executes immediately and inline, before commit, if inside the transaction).

## Decision: Statistics endpoint — single aggregate query (optional, REQ-024-003)

- **Rationale**: Six independent `count()` calls each issue a full table scan/index lookup; a single query with conditional aggregates (`SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END)`, etc.) reduces this to one. Laravel's query builder supports this via `selectRaw()`.
- **Alternatives considered**: Cache the statistics response (rejected — adds staleness/invalidation complexity for what's a straightforward query-count reduction; the simpler fix is preferred per Convention Over Invention).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`EmailDriver::send()` uses `Mail::raw()` synchronously** — this executes inside `SendNotificationJob::handle()`, which itself is queued (`ShouldQueue`). Constitution Principle VII's "long-running work MUST go through a queued Job" is satisfied at the job level; the driver's internal send call does not need its own separate queueing.
- **`statistics()` endpoint authorization** — confirmed via direct read of `NotificationController.php` line 45 that `permission:notifications.show` middleware already covers `statistics` in the `only([...])` list. No auth gap exists; only the query-count concern (REQ-024-003) is real.
- **Vendor API surface absence** — `documentation/modules/notification.md` already documents this as "Planned," consistent with the module's real state; not a compliance gap for this audit.
