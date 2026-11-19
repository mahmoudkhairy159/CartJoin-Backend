# Notification Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active (infra) — code-verified 2026-07-26 (post `024-notification-audit`
> **and** its follow-up review; see "Post-audit review" below).
> Consumed by other modules for delivery; also exposes the
> notification-inbox surfaces below.

**Namespace**: `Modules\Notification`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`, `vendor-api.php` → prefix `/api/{surface}/v1/notifications`

## Responsibility

### Tenant-purpose customer marketing consent (2026-11-18)

Authenticated customers manage opt-in at `GET` / `PUT /api/user/v1/marketing-consents` in the resolved storefront. PUT accepts `purpose` (`offers`, `cart_recovery`), `channel` (`email`, `sms`), `granted` (Boolean), and the current `notice_version` returned by GET. Body `tenant_id` / `user_id` are prohibited. Missing context returns 404; missing authentication returns 401; invalid purpose/channel/notice/body scope returns 422 with the standard validation envelope.

All four preferences default off. The unique scope is `(tenant_id, user_id, purpose, channel)`. The global customer's immutable `users.tenant_id` remains first-registration attribution only and is never the preference scope. Changed choices append an event with the notice version and timestamp; identical retries do not append duplicate events. User-row locking serializes initial/concurrent choices. Guest, blocked, inactive, and self-deleted accounts cannot grant permission. No administrative opt-in or tenant-wide default is provided.

`CustomerMarketingConsentInterface::allows()` fails closed for missing/different tenant context, withdrawn consent, a superseded notice, and an ineligible customer. Future marketing workers must invoke this check at send time and must independently verify channel contact validity and campaign/cart eligibility. This preference foundation does **not** dispatch marketing, enable providers, or retrofit every Notification topic into a campaign. Transactional order/payment/security notifications continue separately; topic subscriptions and read state are not marketing opt-in.

Persistence is in `customer_marketing_consents` and append-only application event writes to `customer_marketing_consent_events`, with purpose/channel values stored as tinyInteger closed sets (1 offers/email; 2 recovery/SMS) and granted as tinyInteger 0/1. The additive module migration has a reversible `down()`. `CustomerMarketingConsentTest` covers resolved tenant vs first-signup attribution, independent purposes/channels, auth/validation, idempotency, withdrawal, old notices and ineligible accounts.

Manages notification infrastructure across all channels: database (in-app),
push (FCM), email (SMTP/Mailgun), and SMS. Provides topic subscriptions,
delivery records, template translations, and channel dispatch.

### Assisted draft inbox reminders

An optional reminder from the Invoice module uses the private database inbox.
Only the authenticated draft buyer in the resolved store can read or mark the
notice. The action URL opens the specific draft on that store with the buyer's
locale. The admin notification centre and other recipient guards exclude these
notices. The reminder and sent receipt commit together so a worker retry can
recover a failed inbox write. See [assisted order drafts](invoice.md#assisted-order-drafts).

## Models

| Model | Table | Key Fields |
|---|---|---|
| `NotificationTopic` | `notification_topics` | `key`, `name`, `type`, `identifier`, `is_system`, `is_active`, `metadata` |
| `Notification` | `system_notifications` | `topic_id`, `user_id`, `user_type`, `type`, `target`, `channel`, `data`, `status`, `is_broadcast`, `recipients_count`, `sent_at`, `read_at` |
| `NotificationTranslation` | `system_notification_translations` | `system_notification_id`, `locale`, `title`, `message` |
| `NotificationUser` | `system_notification_users` | `system_notification_id`, `user_id`, `user_type`, `channel`, `status`, `read_at`, `sent_at` |
| `NotificationSubscription` | `notification_subscriptions` | `topic_id`, `subscriber_id`, `subscriber_type`, `channels`, `is_active`, `subscribed_at`, `unsubscribed_at` |
| `FcmToken` | `fcm_tokens` | `user_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |
| `TenantAdminFcmToken` | `tenant_admin_fcm_tokens` | `tenant_admin_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |
| `AdminFcmToken` | `admin_fcm_tokens` | `admin_id`, `token`, `device_id`, `device_type`, `device_name`, `app_version`, `is_active`, `last_used_at`, `expires_at` |

## Channels

| Channel | Driver | Use Case |
|---|---|---|
| `database` | Laravel notifications | In-app notification bell, dashboards |
| `push` | Firebase FCM | Mobile app alerts, order updates |
| `email` | Laravel Mail + SMTP/Mailgun | Order confirmations, receipts, password reset |
| `sms` | SMS provider (e.g. Twilio, Vonage) | OTP delivery, critical order alerts |

## Commerce Notification Types

| Type Key | Trigger | Recipients | Channels |
|---|---|---|---|
| `order.placed` | User completes checkout | User + Tenant admin | email, database, push |
| `order.confirmed` | Payment webhook succeeds | User | email, push |
| `order.status_changed` | Any order status transition | User | email, push |
| `order.cancelled` | Order cancelled | User | email, push |
| `shipment.dispatched` | Shipment status → dispatched | User | email, push, SMS |
| `shipment.delivered` | Shipment status → delivered | User | push |
| `payment.refunded` | Refund confirmed by provider | User | email, database |
| `inventory.low_stock` | Available stock ≤ threshold | Tenant admin | database, push |
| `contact.new_message` | New contact form submission | Tenant admin | database, push |
| `contact.replied` | Admin replies to contact | User | email |
| `vendor.approved` | Vendor status → approved | Vendor user | email |
| `flash_sale.starting` | FlashSale starts | Subscribed Users | push |
| `cart.abandoned` | Cart idle for configurable TTL | User | push (opt-in) |

## User Notification Preferences

Users control per-type opt-out via `user_notification_settings`.
Rules:
- Transactional notifications (`order.placed`, `order.confirmed`, `payment.refunded`)
  are **mandatory** — they cannot be opted out of
- Marketing notifications (`flash_sale.starting`, `cart.abandoned`) are opt-in

## Dispatch Pattern

Services fire domain events. Listeners pick up the event and dispatch a
queued notification job. The job uses the Notification module's dispatch service.

```
OrderConfirmed event
  → OnOrderConfirmedListener
    → SendOrderConfirmationEmailJob   (queue: default)
    → NotifyTenantAdminNewOrderJob    (queue: default)
```

## Database Tables

### `notification_topics`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `key` | varchar | unique; indexed |
| `name` | varchar | — |
| `description` | text | nullable |
| `type` | varchar | indexed (tenant, role, user_type, custom, system) |
| `identifier` | varchar | nullable; indexed |
| `is_system` | tinyint unsigned | default `0`; indexed |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `metadata` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(type, identifier)`

---

### `system_notifications`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `topic_id` | bigint unsigned | nullable; FK → notification_topics, set null; indexed |
| `user_id` | bigint unsigned | nullable (nullableMorphs) |
| `user_type` | varchar | nullable (nullableMorphs) |
| `type` | varchar | default `custom`; indexed |
| `target` | varchar | nullable; indexed |
| `channel` | varchar | default `database`; indexed |
| `data` | json | nullable |
| `status` | varchar | default `pending`; indexed |
| `is_broadcast` | tinyint unsigned | default `0`; indexed |
| `recipients_count` | integer | default `0`; indexed |
| `sent_at` | timestamp | nullable |
| `read_at` | timestamp | nullable; indexed |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(user_id, user_type)`, `INDEX(status, channel)`, `INDEX(is_broadcast, status)`

---

### `system_notification_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `system_notification_id` | bigint unsigned | FK → system_notifications, cascade |
| `locale` | varchar(10) | indexed |
| `title` | varchar | — |
| `message` | text | — |

Unique: `(system_notification_id, locale)`

---

### `system_notification_users`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `system_notification_id` | bigint unsigned | FK → system_notifications, cascade |
| `user_id` | bigint unsigned | indexed |
| `user_type` | varchar | indexed |
| `channel` | varchar | default `database`; indexed |
| `status` | varchar | default `pending`; indexed |
| `read_at` | timestamp | nullable; indexed |
| `sent_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(system_notification_id, user_id, user_type, channel)`. Indexes: `INDEX(user_id, user_type, read_at)`, `INDEX(user_id, user_type, status)`, `INDEX(system_notification_id, status)`

---

### `notification_subscriptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `topic_id` | bigint unsigned | FK → notification_topics, cascade |
| `subscriber_id` | bigint unsigned | nullable (nullableMorphs) |
| `subscriber_type` | varchar | nullable (nullableMorphs) |
| `channels` | json | nullable; preferred channels |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `subscribed_at` | timestamp | useCurrent |
| `unsubscribed_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(topic_id, subscriber_id, subscriber_type)`. Indexes: `INDEX(subscriber_id, subscriber_type)`, `INDEX(is_active, topic_id)`

---

### `fcm_tokens`

Created by the User module; updated by the Notification module to add device details.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `user_id` | bigint unsigned | nullable; FK → users, cascade |
| `token` | text | nullable (updated to text by Notification migration) |
| `device_id` | varchar | nullable; indexed |
| `device_type` | varchar | nullable; indexed |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tenant_admin_fcm_tokens`

Created by the Tenant module.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_admin_id` | bigint unsigned | nullable; FK → tenant_admins, cascade |
| `token` | text | nullable (updated to text by Notification migration) |
| `device_id` | varchar | nullable |
| `device_type` | varchar | nullable |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_admin_id, is_active)`

---

### `admin_fcm_tokens`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `admin_id` | bigint unsigned | nullable; FK → admins, cascade |
| `token` | text | — |
| `device_id` | varchar | nullable; indexed |
| `device_type` | varchar | nullable; indexed |
| `device_name` | varchar | nullable |
| `app_version` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `last_used_at` | timestamp | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(admin_id, is_active)`, `INDEX(device_id, admin_id)`

---

## Active API Endpoints

Verified against the route files (2026-07-26). `Modules/Notification/tests/Feature/PostmanCollectionMatchesRoutesTest.php`
asserts every notification request in `documentation/postman/*.postman_collection.json`
resolves to a registered route, so these tables cannot silently drift.

### Admin (`admin-api` guard)

```
GET    /api/admin/v1/notifications                        index (management)      notifications.show
GET    /api/admin/v1/notifications/{id}                   show                    notifications.show
GET    /api/admin/v1/notifications/statistics/overview    statistics              notifications.show
PUT    /api/admin/v1/notifications/{id}                   update                  notifications.update
POST   /api/admin/v1/notifications/{id}/mark-as-read      markAsRead              notifications.update
POST   /api/admin/v1/notifications/mark-all-as-read       markAllAsRead           notifications.update
DELETE /api/admin/v1/notifications/{id}                   destroy                 notifications.destroy
POST   /api/admin/v1/notifications/send-notification      sendNotification        notifications.send
POST   /api/admin/v1/notifications/{id}/resend            reSendNotification      notifications.resend
GET    /api/admin/v1/me/notifications                     own inbox               auth only
POST   /api/admin/v1/me/notifications/{id}/mark-as-read   own markAsRead          auth only
POST   /api/admin/v1/me/notifications/mark-all-as-read    own markAllAsRead       auth only
```

`{id}` is constrained with `whereNumber`, and every static segment
(`statistics/overview`, `mark-all-as-read`, `send-notification`) is registered
**before** the `/{id}` wildcard so it can never be swallowed by it.

### Tenant, User and Vendor guards — identical inbox shape

```
GET    /api/{tenant|user|vendor}/v1/notifications                     inbox
GET    /api/{tenant|user|vendor}/v1/notifications/{id}                show
POST   /api/{tenant|user|vendor}/v1/notifications/{id}/mark-as-read   markAsRead
POST   /api/{tenant|user|vendor}/v1/notifications/mark-all-as-read    markAllAsRead
GET    /api/{tenant|user|vendor}/v1/notifications/topics              topics list
GET    /api/{tenant|user|vendor}/v1/notifications/subscriptions       own subscriptions
POST   /api/{tenant|user|vendor}/v1/notifications/topics/subscribe    subscribe
POST   /api/{tenant|user|vendor}/v1/notifications/topics/unsubscribe  unsubscribe
```

All three surfaces share `BaseUserNotificationController`; the concrete
controllers differ only in `guard()`. Every read is recipient-scoped by
`(user_id, user_type)` from the auth context, so `auth:{guard}` is the complete
authorization story — there is **no** `tenant_acl`/`vendor_acl` permission key
for a personal inbox. A TenantAdmin record is tenant-bound and a VendorAdmin
record is vendor-bound, so cross-tenant/cross-vendor leakage is structurally
impossible; another recipient's notification id returns **404, never 403**.

Inbox filters: `read` (bool), `channel`, `status` (`pending|sent|failed`),
`search`, `per_page` (1..100). Topics filters: `type`, `search`.

**Recipient types** (`NotificationUserType`): `1` customer, `2` tenant_admin,
`3` admin, `4` vendor_admin. Platform Admins address vendor admins with
`user_type=4` on `POST /api/admin/v1/notifications/send-notification`.
FCM to vendor admins resolves via the `VendorAdmin::fcmTokens()` relation
(`vendor_admin_fcm_tokens` table) — the same one-row-per-device pattern used
by admins/tenant admins/users. `getUserFcmTokens()` already checked for a
generic `fcmTokens()` relation before falling back to a single `fcm_token`
attribute, so no Notification-module code changed when the relation was added.

## Compliance Audit (`024-notification-audit`) — implemented & merged

Spec `specs/024-notification-audit/` is implemented and merged to `master`
(commit `1c4b2eb`, fast-forward). Three requirement groups closed:

- **REQ-024-001 — Repository base-class compliance (Constitution Principle II,
  NON-NEGOTIABLE).** `NotificationRepository` now `extends CustomBaseRepository`
  (the project's Prettus `BaseRepository` extension), with `model()` returning
  `Notification::class` and an empty `fileFields()` map (no file uploads).
  - The audit's first attempt reshaped the finder to a Prettus-compatible
    `find($id, $columns, $with, $selected, $withCount)`. The follow-up review
    replaced that with the inherited `getOneById($id, $with, $selected, $withCount)`
    (overridden only to always eager-load `translations`), and dropped the custom
    `update()`/`delete()` overrides in favour of the inherited `updateOne()` /
    `deleteOne()` — see "Post-audit review" for why.
  - The custom paginated listing was renamed `getAll()` → `listNotifications()`
    because the inherited `CustomBaseRepository::getAll()` returns an unexecuted
    `Builder` with a different parameter shape; this Notification-specific listing
    returns a `LengthAwarePaginator`.
  - All custom polymorphic-recipient methods (`getUserNotifications`,
    `markAsRead`, `markAsReadForUser`, `markAllAsRead`, `findForUser`) are retained
    unchanged; recipient isolation stays polymorphic via `user_type`/`user_id`
    (no `tenant_id` column is introduced on Notification tables).

- **REQ-024-002 — Atomic broadcast writes.** `NotificationService::sendBroadcast()`
  now wraps the parent-notification creation **and** every per-recipient pivot-row
  write in a single `DB::transaction()` (all-or-nothing, including the parent
  notification on a mid-loop failure). The per-recipient `SendNotificationJob`
  dispatches are collected inside the transaction and dispatched **only after it
  commits** — never while the write transaction is open — avoiding the
  queued-job-sees-uncommitted-data race (notably under the `sync` queue driver).
  `SendNotificationJob` retry/backoff/circuit-breaker/rate-limiting behavior is
  untouched.

- **REQ-024-003 — Single-query statistics.** The Admin `statistics()` endpoint
  replaced its six independent `Notification::count()` / `where(...)->count()`
  calls with one `selectRaw` aggregate using portable `SUM(CASE WHEN ...)`
  (works on SQLite tests and MySQL production). The response envelope, keys,
  values, ordering, and 200 status code are unchanged.

## Post-audit review (2026-07-26)

A follow-up review of the `024-notification-audit` implementation found two
regressions the audit itself introduced, several defects it did not look for,
and one architectural violation outside its scope. All are fixed.

### Regressions introduced by the audit

| Defect | Effect | Fix |
|---|---|---|
| `find()` was reshaped to `find($id, $columns, $with, …)` but the three Admin controller call sites still passed the relation list positionally as `$columns` | `user`, `topic`, `users`, `users.user` silently stopped eager-loading, so `whenLoaded()` dropped them from every admin `show`/`update`/`mark-as-read` payload | Dropped the Prettus-shim finder; controllers now go through the service to the inherited `getOneById($id, $with, …)`. Regression-covered by `NotificationRoutingAndEagerLoadingTest`. |
| Custom `update()`/`delete()` overrides duplicated `CustomBaseRepository::updateOne()`/`deleteOne()` | Divergent semantics (Prettus `update()` returns the model; this returned `bool`) and no transaction/file handling | Overrides removed; the inherited `updateOne()`/`deleteOne()` are used. |

### Defects the audit did not cover

- **Route wildcard shadowing.** On the tenant and user surfaces `GET
  /notifications/{id}` was registered *before* `GET /notifications/topics`, so
  `/topics` and `/subscriptions` dispatched to `show('topics')` and blew up on
  the `int $id` parameter. Static segments now precede the wildcard on every
  surface and `{id}` is `whereNumber`-constrained.
- **`NotificationUserType::label()` always threw.** It matched an `int` against
  enum *cases* with no `default` arm, so every call raised
  `UnhandledMatchError` — including the Admin controller's `invalid-user-type`
  and `no-users-found` error paths, which turned a 400/404 into a 500. Now
  matches on `tryFrom()` with a `default`.
- **Job backoff was always zero.** `public int $backoff` was computed in the
  constructor, where `attempts()` is always `0`, so the documented exponential
  backoff never applied and a rate-limited job was re-released with no delay
  (worker spin). Replaced with a `backoff(): array` method (`[2, 4, 8]`), which
  Laravel evaluates at release time; `calculateBackoff()` (used by the manual
  `release()` calls) is now floored at 2s.
- **Missing authorization.** `update`, `destroy`, `markAsRead` and
  `markAllAsRead` had **no** permission middleware — any authenticated admin
  could edit or delete any notification. Added `notifications.update` and
  `notifications.destroy` to `config/acl.php` (+ `lang/{en,ar}`) and wired the
  middleware.
- **Information disclosure.** `index`, `sendNotification` and `test` returned
  `$e->getMessage()`, `$e->getFile()` and `$e->getLine()` to the client. All
  controller catch blocks now log server-side and return the generic
  `basemodule::app.something-went-wrong` 500.
- **Unvalidated polymorphic input.** Admin `markAllAsRead` accepted an arbitrary
  `user_type` string that reached the repository's polymorphic scoping. It is
  now a `MarkAllAsReadRequest` with `Rule::in([...])` over the four known
  recipient models.

### Architecture and cleanup

- **`Controller → Service → Repository` is now enforced.** Every controller
  previously injected `NotificationRepositoryInterface` and several also used
  `Notification::` directly (statistics raw query, translation writes, resend
  lookup) plus `app(NotificationServiceInterface::class)` service location. All
  controllers now depend on `NotificationServiceInterface` alone; the service
  gained a read/management surface (`listNotifications`, `getNotification`,
  `updateNotification`, `deleteNotification`, `markNotificationAsRead`,
  `getStatistics`, `getInbox`, `findInboxNotification`,
  `markInboxNotificationAsRead`, `markInboxAsRead`, `getActiveTopics`,
  `subscribe`, `unsubscribe`, `resendNotificationById`).
- **`NotificationRepositoryInterface` removed.** It was the only repository
  interface in the entire codebase — every other module binds just the service
  contract and injects the concrete repository. `NotificationRepository` is now
  a plain `CustomBaseRepository`, resolved directly by the service and the job.
- **Statistics moved out of the controller** into
  `NotificationRepository::statistics()`, and the aggregate aliases were renamed
  off the reserved word `read` (backtick-quoted, MySQL/SQLite-only) to
  `read_count`/`unread_count`, so the query is also PostgreSQL-portable. The
  public payload keys are unchanged.
- **`updateNotification()` is transactional** — the row update and the
  translation sync can no longer half-apply.
- **Removed:** the debug-only `POST /api/admin/v1/notifications/test` endpoint
  (it ignored its own validated input, hardcoded `SYSTEM_ANNOUNCEMENT` +
  `['database','fcm']`, carried ~40 lines of commented-out code, had no
  permission middleware, and leaked exception file/line); the dead
  `notification_user_id => null` broadcast payload key (the job resolves the
  pivot row by `notification_id`+`user_id`+`user_type`+`channel`); an unused
  `$userLocale` in `sendToTopic()`; and the commented-out middleware block.
- **Contracts realigned.** `NotificationServiceInterface` was missing the
  `$target` / `$useBroadcast` parameters the implementation actually declares,
  and `sendSystemNotification()`/`sendCustomNotification()` typed `$target` as
  `?int` while every caller and consumer passes `?string`. Fixed.
- **Form Requests.** Inline `$request->validate()` calls in `update`,
  `markAllAsRead` and `topics` were replaced with `UpdateNotificationRequest`,
  `MarkAllAsReadRequest` and `TopicIndexRequest`, all extending
  `BaseFormRequest` (which supplies the mandatory `failedValidation()` override).

### Vendor guard surface (new)

`vendor-api.php` was an empty stub. The vendor admin inbox + topic
subscriptions are now implemented via `Vendor\NotificationController` extending
the shared `BaseUserNotificationController` (see the endpoint table above), and
`VendorAdmin` became a first-class recipient:
`NotificationUserType::VENDOR_ADMIN = 4`, `NotificationTarget::ALL_VENDOR_ADMINS = 7`
/ `SPECIFIC_VENDOR_ADMINS = 8`, `config/config.php` `user_types.vendor_admin`,
and `determineNotificationTarget()` rewritten from an `if/elseif` chain to a
`match` over the four recipient classes.

### Known remaining gap (not fixed — flagged only)

`SendNotificationJob`'s FCM "filter already-successful tokens on retry" path is
dead: `storeSuccessfulTokens()` is never called, so the cache
`getSuccessfulTokens()` reads is always empty. It is also unreachable by
design — the job treats *any* successful token as overall success and does not
retry, so the only retry path has an empty successful-token set. Removing it
touches the job's retry logic, which `specs/024-notification-audit` explicitly
puts out of scope; it should be handled by a dedicated spec.

**Tests:** `Modules/Notification/tests/Feature/` — 6 files, 48 tests, all
passing (`php artisan test --testsuite=Notification`). The Notification
testsuite is registered in `phpunit.xml`. Existing
send/broadcast/read/mark-read/topic-subscription API behavior is otherwise
unchanged.

## Dependencies

None — Notification is base infrastructure. All commerce modules depend on it.

## Local SMS adapter — 18 November 2026

`NOTIFICATION_TEST_SMS_ENABLED=true` selects a no-network SMS transport in local/testing. It keeps the latest recipient message encrypted in private cache for ten minutes, indexed by a normalized phone hash. The OTP framework bridge uses the same adapter, and notification metadata records `delivery_mode=test_local_outbox`. This represents simulation acceptance, not provider delivery.

Authorized local developers may use `php artisan notifications:read-test-sms <demo-phone>` to inspect a test message. The command and adapter refuse production access even if flagged on. Never capture OTP output in guides/media. When no generic live SMS transport is selected, the SMS driver returns failure rather than logging a pretend send as success. Existing configured live OTP transport remains separate when test mode is disabled.

## Dedicated cart reminder test acceptance

`MarketingTestTransportInterface` is independent of generic Notification drivers and OTP delivery. `NOTIFICATION_MARKETING_TEST_ENABLED` defaults false and remains hard-disabled outside local/testing. Cart calls it only inside a database transaction after current consent, explicit phone proof, tenant/customer/cart and commerce checks. It records one encrypted acceptance per immutable tenant/delivery key and uses the buyer's preferred language. It performs no network delivery. Acceptance and Cart episode status commit atomically; retries reuse the same key.

The encrypted recipient/message payload has a one-day TTL. An hourly central `ExpireMarketingTestPayloads` infrastructure job removes expired payload content, including inactive stores, while preserving recipient-free dedup tombstones. No contact/message is exposed by the tenant recovery list. See [Cart recovery pilot](../planning/30-cart-recovery-test-pilot.md) for queue, permission, suppression and reporting boundaries. Email campaigns, provider receipts, live marketing and conversion attribution remain unimplemented.

## Review reminder acceptance

`ReviewReminderTransportInterface` has a dedicated guarded implementation and never invokes generic Notification delivery jobs. Review's transactional inbox write and SMS test acceptance use stable Review-specific keys, with permanent acceptance kinds 3 (inbox) and 4 (Review SMS) in the shared test acceptance ledger. Kinds 1/2 retain their prior meaning. Matching receipts are checked for tenant/kind/purpose before replay; expired encrypted payloads do not erase the dedup namespace. The existing central payload cleanup covers all kinds.

`NOTIFICATION_REVIEW_REMINDER_TEST_ENABLED` defaults false and is hard-disabled outside local/testing. The new independent consent purpose `purchase_feedback=3` grants neither offers nor Cart recovery permission, and existing choices never grant it. See [Review reminder operations](../planning/31-review-reminder-operations.md) for immutable timing, recipient proof, channel outcomes and guarded operator recovery. Inbox availability and test acceptance are not claims of external delivery.
