# Quickstart: Verifying the Notification Module Audit

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later.

## Scenario 1: Repository still behaves identically after extending CustomBaseRepository

1. As Platform Admin, send a single notification and a broadcast notification — expect identical response shapes/status codes to pre-audit behavior.
2. As User, list/read/mark-read notifications — expect identical behavior; confirm `NotificationRepository`'s polymorphic user-type queries still resolve correctly for both User and TenantAdmin recipients.

## Scenario 2: Broadcast write atomicity

1. Trigger a broadcast to multiple recipients where one recipient's pivot-row write is forced to fail (e.g. via a test that violates the unique constraint on `system_notification_users` mid-loop).
2. Expect the entire write phase to roll back — no partial pivot rows persist, and no job was dispatched for that broadcast (since dispatch happens after commit and commit never happened).
3. Trigger a normal, fully-successful broadcast — expect the notification + all pivot rows to persist, and a `SendNotificationJob` dispatched per recipient, exactly as before.

## Scenario 3: Statistics endpoint

1. As Platform Admin with `notifications.show`, call `GET /statistics/overview` — expect the same JSON shape and values as before the change.
2. Using query logging (`DB::listen` or Laravel Debugbar in a test), confirm the endpoint issues 1 query instead of 6.

## Scenario 4: No regression on send/read/topic flows

1. Run existing feature tests (or new ones, per Principle VII) for single-send, broadcast, mark-as-read, and topic subscribe/unsubscribe on all 3 surfaces — all must pass unchanged.
2. Confirm `SendNotificationJob`'s retry count, backoff timing, circuit breaker, and rate limiting are unaffected (no changes made to the job itself).
