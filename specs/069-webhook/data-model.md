# Data Model: Outbound Tenant Webhooks

## TenantWebhook (`tenant_webhooks`)

Existing fields are retained and corrected with casts.

| Field | Type / rule | Purpose |
|---|---|---|
| `id` | bigint PK | Internal identity |
| `tenant_id` | FK tenants, cascade | Mandatory tenant ownership |
| `url` | varchar, HTTPS/443 public URL | Delivery destination |
| `secret` | encrypted text, non-null after migration | HMAC key, never serialized |
| `events` | JSON array | Canonical catalog names |
| `is_active` | tinyint 0/1 | Tenant/operator activation state |
| `failure_started_at` | timestamp nullable | Start of uninterrupted failure window |
| `consecutive_failures` | unsigned integer default 0 | Health counter |
| `disabled_at` | timestamp nullable | Auto-disable marker/notification guard |
| `blocked_at` | timestamp nullable | Platform abuse block |
| `blocked_by_admin_id` | nullable FK admins, null on delete | Attributable platform action |
| `block_reason` | varchar(500) nullable | Operator reason |
| `secret_last_rotated_at` | timestamp nullable | Rotation audit time |
| `last_triggered_at` | timestamp nullable | Most recent attempted delivery |
| `last_status_code` | unsigned smallint nullable | Most recent HTTP result |
| timestamps | timestamps | Lifecycle audit |

Indexes: `(tenant_id,is_active)`, `(is_active,failure_started_at)`, `blocked_at`.

Rules:

- Tenant activation requires `blocked_at IS NULL`.
- A success sets `failure_started_at = NULL`, `consecutive_failures = 0`, and
  `disabled_at = NULL` without overriding a platform block.
- Auto-disable sets `is_active = 0` and `disabled_at` once.

## TenantWebhookDelivery (`tenant_webhook_deliveries`)

| Field | Type / rule | Purpose |
|---|---|---|
| `id` | bigint PK | Internal identity |
| `public_id` | UUID unique | External idempotency/delivery ID |
| `tenant_id` | FK tenants, cascade | Direct tenant scope |
| `tenant_webhook_id` | FK subscriptions, cascade | Parent subscription |
| `event_key` | char(64) | Deterministic producer-event digest |
| `event_type` | varchar | Canonical v1 event name |
| `schema_version` | unsigned tinyint default 1 | Payload contract version |
| `occurred_at` | timestamp | Producer occurrence time |
| `payload` | JSON | Queryable redacted event data |
| `payload_body` | long text | Exact immutable serialized envelope bytes |
| `signature_timestamp` | unsigned bigint | Timestamp used by all attempts |
| `status` | tinyint enum cast | pending=1, delivered=2, failed=3, exhausted=4, cancelled=5 |
| `http_status_code` | unsigned smallint nullable | Last response code |
| `response_body` | text nullable, max 8 KiB | Last bounded response excerpt |
| `last_error` | varchar(1000) nullable | Sanitized last failure |
| `attempt_count` | unsigned tinyint default 0 | Automatic attempts only, max 6 |
| `manual_replay_count` | unsigned integer default 0 | Manual replay audit counter |
| `next_retry_at` | timestamp nullable | Scheduler eligibility |
| `first_attempted_at` | timestamp nullable | First network attempt |
| `delivered_at` | timestamp nullable | First/most recent success |
| `exhausted_at` | timestamp nullable | Automatic retry exhaustion |
| timestamps | timestamps | Lifecycle audit |

Unique: `(tenant_webhook_id,event_key)`. Indexes:
`(tenant_id,status)`, `(tenant_webhook_id,status)`, `(status,next_retry_at)`.

## TenantWebhookDeliveryAttempt (`tenant_webhook_delivery_attempts`)

Append-only record for every automatic or manual network attempt.

| Field | Type / rule | Purpose |
|---|---|---|
| `id` | bigint PK | Attempt identity |
| `tenant_id` | FK tenants, cascade | Direct tenant scope |
| `tenant_webhook_delivery_id` | FK deliveries, cascade | Stable delivery parent |
| `attempt_number` | unsigned integer | Total chronological attempt number |
| `trigger` | tinyint enum cast | automatic=1, manual=2, test=3 |
| `requested_by_type/id` | nullable morph columns | Manual actor attribution |
| `http_status_code` | unsigned smallint nullable | Response code |
| `response_body` | text nullable | Bounded response excerpt |
| `error` | varchar(1000) nullable | Sanitized failure |
| `started_at` / `completed_at` | timestamps | Duration/health metrics |
| timestamps | timestamps | Audit |

Unique: `(tenant_webhook_delivery_id,attempt_number)`.

## Enums

- `TenantWebhookDeliveryStatus:int`: `PENDING=1`, `DELIVERED=2`, `FAILED=3`,
  `EXHAUSTED=4`, `CANCELLED=5`; includes project-standard helper methods.
- `WebhookAttemptTrigger:int`: `AUTOMATIC=1`, `MANUAL=2`, `TEST=3`; includes
  project-standard helper methods.

## Service Contracts

- `WebhookServiceInterface`: tenant CRUD/read, secret rotation, test, tenant
  delivery log, manual replay, admin health, block, unblock.
- `WebhookDispatcherServiceInterface`: validate catalog name and atomically create
  queued deliveries with deterministic event keys.

## State Transitions

```text
pending -> delivered
pending -> failed -> pending (scheduled retry)
failed  -> exhausted (sixth automatic failure)
failed|exhausted|delivered -> same delivery replayed manually -> delivered|failed
pending|failed -> cancelled (subscription inactive/blocked/deleted before connect)
```

Automatic retries alone increment `attempt_count`; every connection creates an
attempt row. Manual replay never restores automatic retry eligibility.
