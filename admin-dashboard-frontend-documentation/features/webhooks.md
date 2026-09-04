# Webhooks — Ops (oversight + platform kill-switch)

Cross-tenant view of tenant outbound webhooks and their deliveries, plus the platform-level
block/unblock kill-switch. There is **no single-webhook show** and **no admin replay** — manual
retry is tenant-only. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Webhook/routes/admin-api.php` — five routes; `auth:admin-api` on the group,
permissions in the controller constructor:

| Verb | Path | Permission | Purpose |
|---|---|---|---|
| GET  | `/api/admin/v1/webhooks`                                  | `webhook-deliveries.show` | Webhook registrations (all tenants) |
| GET  | `/api/admin/v1/webhooks/deliveries`                       | `webhook-deliveries.show` | Delivery queue across tenants |
| GET  | `/api/admin/v1/webhooks/{webhook}/deliveries/{delivery}`  | `webhook-deliveries.show` | One delivery + its attempts |
| POST | `/api/admin/v1/webhooks/{webhook}/block`                  | `webhooks.block`          | Platform kill-switch on |
| POST | `/api/admin/v1/webhooks/{webhook}/unblock`                | `webhooks.unblock`        | Platform kill-switch off |

ACL (`config/acl.php`): exactly those three keys. `per_page` read (default 15) on both lists;
filters forwarded as the raw bag.

## Response shapes

**Webhook row** (`AdminWebhookResource`, extends the tenant resource): `id`, `tenant_id`, `url`,
`events` (string array — event names like `order.placed`, `payment.succeeded`; **no events enum
class**, tolerate unknown values), `is_active` (0/1), `is_blocked` (computed bool),
`block_reason`, `consecutive_failures`, `failure_started_at`, `disabled_at` (automatic
disablement — separate from block), `secret_last_rotated_at`, `last_triggered_at`,
`last_status_code`, timestamps. **The signing secret is never serialized** — nothing to reveal,
don't build a reveal affordance. Webhooks eager-load `tenant`.

**Delivery row** (`AdminWebhookDeliveryResource`): `id` — a **UUID `public_id`**, not an int,
`tenant_id`, `webhook_id`, `event_type`, `schema_version` (int), `occurred_at`, `payload`
(outbound JSON — renderable as-is), `status` — serialized as the **enum case NAME string**:
`PENDING | DELIVERED | FAILED | EXHAUSTED | CANCELLED` (int-backed enum, name on the wire),
`http_status_code`, `response_body`, `last_error`, `attempt_count`, `manual_replay_count`,
`next_retry_at`, `delivered_at`, `exhausted_at`, `created_at`. Show adds `attempts[]`:
`{ id, attempt_number, trigger` (`AUTOMATIC | MANUAL | TEST` name string), `requested_by_type/id`,
`http_status_code`, `response_body`, `error`, `started_at`, `completed_at` }.

## Filters

Webhooks: `search` (URL LIKE), `tenantId`, `isActive`, `event` (JSON-contains), `blocked`
(1/0 → whereNotNull/whereNull `blocked_at`), `disabled`, `dateRange`.
Deliveries: `search` (event_type LIKE), `status` (name string or int), `tenantId`,
`tenantWebhookId`, `eventType`, `deliveryId` (public_id), `dateRange`.

## Block / unblock

- `POST /webhooks/{webhook}/block` — body `{ reason }` required (max 500;
  `BlockWebhookRequest`, `tenant_id prohibited`). Sets `is_active=0`, stamps `blocked_at`,
  `blocked_by_admin_id`, `block_reason`. Unknown webhook → 404.
- `POST /webhooks/{webhook}/unblock` — **no body**. Clears the block stamps.
- **Block ≠ automatic disablement**: `disabled_at` (the failure back-stop) is separate state; an
  unblock does not clear it. Show both states distinctly — "platform-blocked" vs
  "auto-disabled after consecutive failures".
- There is **no replay/resend on admin**. If an operator wants a redelivery, point them to the
  tenant app; `manual_replay_count` on a delivery row proves the tenant already did it.

## Ops model (for the screen's copy)

`DeliverWebhookJob` runs on `default` with **tries=1** — job-level failure is final; the retry
ladder is policy-driven per attempt (jittered 1m/5m/30m/2h/12h) tracked in `attempts[]`.
`RetryFailedWebhookDeliveriesJob` sweeps on the `maintenance` queue every 5 minutes. So
`next_retry_at` in the past + status `FAILED` = exhausted or awaiting the sweeper, not a bug.

`documentation/modules/webhook.md` agrees on all five routes, the three keys, and the int-backed
statuses — no drift.
