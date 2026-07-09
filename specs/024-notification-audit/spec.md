# Notification Module — Compliance Audit

> **Status**: Draft
> **Phase**: Cross-cutting (Marketplace Foundation, per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 024

## Overview

`Notification` is the platform's multi-channel messaging module (database, email, SMS, FCM push), dispatching to Admin/TenantAdmin/User recipients with topic subscriptions, broadcast sends, and a queued delivery pipeline. Confirmed via full code read: this module has substantial, well-built real business logic — it is the most mature module audited in this tier, with a 1,393-line service, a resilient queued job (retries, exponential backoff, circuit breaker, rate limiting), and excellent existing documentation. This audit found one real Constitution Principle II violation (Repository doesn't extend the required base class) and two smaller hardening gaps. **Zero behavior regression** for everything already correct — the vast majority of this module stays untouched.

## Clarifications

### Session 2026-07-07

- Q: `NotificationRepository` implements `NotificationRepositoryInterface` directly but does not extend Prettus `BaseRepository` (confirmed by reading the class declaration — no `extends` clause at all). Constitution Principle II states repositories "MUST extend `Prettus\Repository\Eloquent\BaseRepository`," a NON-NEGOTIABLE principle per Governance. Given the repository's complexity (polymorphic `user_type`/`user_id` targeting, a separate pivot table `system_notification_users`, custom pagination), should the fix migrate it fully onto Prettus `BaseRepository`/`CustomBaseRepository`, or document a narrow, justified exception? → A: Migrate it onto `CustomBaseRepository` (the project's Prettus extension used by every other repository in the codebase). Principle II is NON-NEGOTIABLE and Governance states plans violating I/II/IV "are rejected" — there is no exception path in this constitution, so the correct plan is to do the migration carefully (the polymorphic/pivot logic can live in repository methods on top of the inherited base, exactly as `CoreConfigRepository`-style custom methods coexist with base CRUD elsewhere), not to waive the requirement.
- Q: The broadcast send flow (`NotificationService::sendBroadcast()`) creates the parent notification, then loops recipients creating pivot rows and dispatching a queued job per recipient, with no `DB::transaction()` wrapping the loop. Should the fix wrap the entire loop (notification + all pivots + all job dispatches) in one transaction, or only the pivot-row writes (excluding job dispatch, since queued dispatch inside an open transaction can dispatch a job before the transaction commits, risking the job running against not-yet-committed rows)? → A: Wrap only the database writes (notification creation + pivot rows) in the transaction; dispatch jobs after the transaction commits. This avoids the well-known "queued job sees uncommitted data" race condition while still making the DB writes atomic — matching how Laravel's own `DB::afterCommit` / post-commit dispatch pattern is meant to be used.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `admin-api` | Send/broadcast notifications, view delivery statistics, manage topics |
| Tenant Admin | `tenant-api` | View and manage their own received notifications |
| Customer | `user-api` | View, mark-read, and manage their own received notifications, manage topic subscriptions |

## User Stories

- As a **maintainer**, I want **`NotificationRepository` to extend the project's standard Prettus-based repository class**, so that Notification follows the same Repository pattern as every other module and doesn't silently diverge from Principle II.
- As a **Platform Admin**, I want **broadcast sends to be atomic at the database-write level**, so that a mid-broadcast failure can't leave some recipients with pivot rows and others without, in a way that's hard to reconcile.
- As a **maintainer**, I want **the statistics endpoint to run one efficient aggregate query instead of six separate COUNT queries**, so that it scales as the notifications table grows.

## Functional Requirements

### Repository Pattern Compliance (Principle II)

**REQ-024-001**: `NotificationRepository` must extend `CustomBaseRepository` (the project's Prettus `BaseRepository` extension), preserving all of its existing custom methods (polymorphic user-type/user-id targeting, pivot-table queries, custom pagination) as additional methods on top of the inherited base CRUD.
- Acceptance: `NotificationRepository` class declaration shows `extends CustomBaseRepository implements NotificationRepositoryInterface`; every existing public method (used by `NotificationService`) continues to return identical results for identical inputs.

### Transaction Discipline for Broadcast

**REQ-024-002**: `NotificationService::sendBroadcast()` must wrap the parent-notification creation and all per-recipient pivot-row writes in a single `DB::transaction()`, with queued job dispatches (`SendNotificationJob::dispatch()`) occurring after the transaction commits, not inside it.
- Acceptance: A broadcast to N recipients either creates the notification + all N pivot rows, or none of them, on any exception during the write loop; job dispatches only ever reference committed rows.

### Statistics Endpoint Efficiency (optional hardening)

**REQ-024-003**: The Admin `statistics()` endpoint should replace its six independent `Notification::count()`/`Notification::where(...)->count()` calls with a single aggregate query (e.g. one query with conditional `SUM(CASE WHEN ...)` or Laravel's `selectRaw` aggregate pattern).
- Acceptance: The endpoint returns identical statistics payload shape and values; the number of database queries the endpoint issues drops from 6 to 1 (verifiable via query log/Debugbar in a feature test).

## Success Criteria

- `NotificationRepository` extends the project's standard repository base class, matching every other module's Repository layer — zero deviation remains.
- A broadcast send that fails partway through leaves the database in a consistent all-or-nothing state for the write phase.
- The statistics endpoint's database query count drops from 6 to 1 with no change to the returned data.
- No behavior change to any already-working send/broadcast/read/mark-read/topic-subscription endpoint, and no change to the job's retry/backoff/circuit-breaker/rate-limiting behavior (all confirmed already compliant with Constitution Principle VII).

## Tenant Isolation Rules

- `system_notifications` and `system_notification_users` are scoped by the polymorphic `user_id`/`user_type` recipient, not a `tenant_id` column — a TenantAdmin's notifications are inherently scoped to that TenantAdmin record, which is itself tenant-bound. This existing pattern is correct and unchanged by this audit.
- No cross-tenant notification leakage risk was found in the repository's recipient-scoping logic during this audit.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Notification (`system_notifications`) | A sent or broadcast message with type/channel/status | Indirectly, via polymorphic recipient |
| NotificationUser (`system_notification_users`) | Per-recipient delivery/read-state pivot row | Indirectly, via polymorphic recipient |
| Topic | Subscribable notification topic | No (platform-wide catalog) |

## Edge Cases

- What happens if the transaction in REQ-024-002 commits but a subsequent job dispatch throws (e.g. queue connection down)? → Existing `SendNotificationJob` retry/failed-job handling already covers dispatch-level failures; this audit only changes where the transaction boundary sits, not the job's own resilience, which is already compliant.
- What happens to in-flight broadcasts using the old (non-transactional) code path during a rolling deploy of REQ-024-002? → Out of scope for this audit spec (a deployment/ops concern, not a spec-level requirement); noted as an Assumption below.

## Assumptions

- The migration to `CustomBaseRepository` in REQ-024-001 is a mechanical refactor (extend the base class, keep all existing custom methods), not a rewrite of the polymorphic targeting logic itself — that logic's behavior does not change.
- Rolling-deploy consistency during the REQ-024-002 change is an operational concern handled at deploy time (e.g. draining the queue before deploying), not something this spec needs to solve.
- The Vendor API surface (`routes/vendor-api.php`) does not exist and is documented in `documentation/modules/notification.md` as intentionally "Planned" — not treated as a gap in this audit (see Out of Scope).
- `EmailDriver`'s use of `Mail::raw()` (a plain-text send, not a Mailable class) runs inside the already-queued `SendNotificationJob`, so Constitution Principle VII ("long-running work MUST go through a queued Job") is already satisfied at the job level — confirmed by reading `EmailDriver.php` directly. Not treated as a gap.

## Dependencies

- **Requires**: Core, Area (both audited in this same tier) — Notification has no functional dependency on either, but shares the same dependency tier per the rollout's processing order.
- **Enables**: Every commerce module that sends notifications (Order, Payment, Refund, etc. in later tiers) depends on Notification's `NotificationServiceInterface` being stable and compliant.

## Out of Scope

- No new Notification features, channels, or entities.
- No change to `SendNotificationJob`'s retry/backoff/circuit-breaker/rate-limiting logic — already compliant with Principle VII.
- No Vendor API surface added — documented as future work in `documentation/modules/notification.md`, not this audit's concern.
- No change to `EmailDriver`/`SmsDriver`/`FcmDriver` send logic beyond what REQ-024-001/002 mechanically require.
