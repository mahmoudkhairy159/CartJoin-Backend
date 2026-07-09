# Phase 1 Data Model: Notification Module — Compliance Audit

No new entities, no migrations. Documented for completeness.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Notification | `system_notifications` | topic_id, user_id/user_type (polymorphic), type, channel, data (JSON), status, is_broadcast, recipients_count, sent_at, read_at | Indirectly, via polymorphic recipient |
| NotificationUser | `system_notification_users` | system_notification_id (FK cascade), user_id, user_type, channel, status, read_at, sent_at | Indirectly, via polymorphic recipient |

## Repository Change (code-level, not schema)

| Before | After |
|---|---|
| `class NotificationRepository implements NotificationRepositoryInterface` (no base class) | `class NotificationRepository extends CustomBaseRepository implements NotificationRepositoryInterface` — all existing custom methods (polymorphic targeting, pivot queries, custom pagination) retained unchanged as additional methods |

## Transaction Boundary Change (code-level, not schema)

| Before | After |
|---|---|
| `sendBroadcast()`: creates notification, loops recipients creating pivot rows AND dispatching `SendNotificationJob` per iteration, no transaction | `sendBroadcast()`: `DB::transaction()` wraps notification creation + all pivot-row writes only; job dispatches for all recipients happen in a loop after the transaction returns/commits |

## State Transitions

None — no lifecycle model change. Notification/NotificationUser status transitions (pending → sent → read, or → failed) are unchanged; only the write-atomicity and dispatch-timing around broadcast creation change.
