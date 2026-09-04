# Notifications — Ops

Admin notification operations: the platform inbox (CRUD-ish), delivery statistics, the broadcast
composer, and the operator's own `/me` inbox. Verified against source 2026-09-04 — including a
correction to the plan's C1 pagination note.

## Backend contract (verified against source)

`Modules/Notification/routes/admin-api.php` — 12 routes under `/api/admin/v1`; `auth:admin-api`
on the group, permissions in the controller constructor (`NotificationController.php:44-48`):

| Verb | Path | Permission |
|---|---|---|
| GET    | `/notifications`                        | `notifications.show`    |
| GET    | `/notifications/{id}`                   | `notifications.show`    |
| PUT    | `/notifications/{id}`                   | `notifications.update`  |
| DELETE | `/notifications/{id}`                   | `notifications.destroy` |
| POST   | `/notifications/{id}/mark-as-read`      | `notifications.update`  |
| POST   | `/notifications/{id}/resend`            | `notifications.resend`  |
| POST   | `/notifications/mark-all-as-read`       | `notifications.update`  |
| GET    | `/notifications/statistics/overview`    | `notifications.show`    |
| POST   | `/notifications/send-notification`      | `notifications.send`    |
| GET    | `/me/notifications`                     | — (auth only)           |
| POST   | `/me/notifications/{id}/mark-as-read`   | — (auth only)           |
| POST   | `/me/notifications/mark-all-as-read`    | — (auth only)           |

Note the route names: `mark-all-as-read` (not `mark-all`), and the `/me/*` trio carries **no
permission gate at all** — any authenticated admin sees their own inbox.

## Pagination — C1 correction

- **The admin index collection uses `data[]`** (standard `data` + `pagination` block, plus an
  extra `has_more_pages` key) — the plan's C1 claim that `NotificationCollection` uses `items[]`
  applies **only to the Shared collection** backing `/me/notifications`, which emits
  `items[]` + full `pagination`. The `ApiClient` normalizer already handles both; assert each
  against its own fixture.
- `per_page` read explicitly, default 15. Filters (`NotificationFilter`, camelCase): `search`,
  `userId`, `userType`, `type` (single or array), `channel` (single/array), `status`
  (single/array), `readAt` (`'null'` / `'not_null'` / exact), `topicId`, `createdAtRange`,
  `isBroadcast`. **The index is hard-filtered to `channel = 'database'`** (constant, forced in
  the controller) — email/sms/fcm rows never appear in this list, by design.

## Response shapes

`NotificationResource` (admin): `id`, `title` (locale-resolved), `message`, `type` (string
value) + `type`'s int label twin, `channel` (plain string: `database|email|sms|fcm`), `status`
(plain string: `pending|sent|failed`), `read_at`, `sent_at`, `is_broadcast`, `target` (int 1–8) +
`target_label`, `user_type` (int 1–4), plus conditionals: `recipients_count` (broadcasts),
`translations[] {locale, title, message}`, `topic {id,key,name}`,
`user {…}` (single-recipient) **or** `users[] {…, user{…tenant?}}` (broadcast recipients).

- **`channel` and `status` are NOT enum classes** — no generated enums; hand-write the unions.
- `NotificationType` is **string-backed** (`custom`, `customer_created`, …,
  `payment_received`, `system_update` — 12 cases); `NotificationTarget`/`NotificationUserType`
  are int-backed 1–8 / 1–4.
- Quirk: `recipients_count` reads `$this->recipients_count ?? 0` while the query counts
  `users_count` — broadcast recipient counts can show 0. Treat as **LIM-OPEN-1** (backend fix:
  align the count key); don't build a feature on the number until then.
- `/me/notifications` rows: `id, title, message, type, channel, status, data, is_read, read_at,
  sent_at, created_at, topic?`.
- **`GET /notifications/statistics/overview`** — flat, non-paginated:
  `{ total, sent, pending, failed, read, unread }` (ints).

## Writes

- **Broadcast composer** — `POST /notifications/send-notification`
  (`SendNotificationRequest`): `user_type` (required int 1–4: customer/tenant-admin/admin/
  vendor-admin) **or** `user_ids[]` (specific users); `title`/`message` (nullable at request
  level — required per translation entry instead); `channels[]` (`database|email|sms|fcm`,
  min 1 — controller defaults `[database, fcm]`); optional `type`, `data`, `translations`.
  **No scheduling, no attachments.** Empty audience → 404 ("No users found"); unknown id in
  `user_ids` → 404; bad `user_type` → 400/422. Response reports `{user_type|user_ids,
  recipients_count, channels, title, message, translations}`.
- **`POST /{id}/resend`** — no FormRequest; optional `locale` body. Only `failed`/`pending`
  notifications are resendable; wrong status → **422 with a raw exception message** (render it,
  don't parse it).
- **`PUT /{id}`** (`UpdateNotificationRequest`): `topic_id`, `type`, `channel`, `status`, `data`,
  `translations{title,message}`. Update/destroy of a missing id → **400** here, not 404 — the
  controller null-checks. Tolerate both in the error handler.

## Realtime (D12 re-verified)

**Zero `ShouldBroadcast` events exist** repo-wide as of 2026-09-04. The polling
`NotificationTransport` (plan §9.2) remains the correct and only implementation; the Pusher swap
is still blocked on backend work, not frontend.

## Ops notes

Delivery is queued: `SendNotificationJob` on the `default` queue (tries 3, 120s timeout,
exponential backoff, per-channel queue overrides via `notification.channel_queues`). "Resend"
re-dispatches; a stuck `pending` row means the queue, not the API.

`documentation/modules/notification.md:249-265` agrees on all 12 routes and all five permission
keys — the drift is only the collection-key nuance corrected above.
