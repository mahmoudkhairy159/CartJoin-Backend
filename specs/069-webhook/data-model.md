# Data Model: Webhook Module Implementation

No new migrations. `tenant_webhooks`/`tenant_webhook_deliveries` (already
migrated) are sufficient.

## Entities (existing schema, enum cast added)

### TenantWebhook (`tenant_webhooks` table)

| Field | Type | Notes |
|---|---|---|
| `secret` | text, `encrypted` cast | Reversible (research.md R2) — never one-way hashed |
| `events` | json | Subscribed event names; can include not-yet-real event keys (they simply never trigger) |
| `is_active` | tinyint | Set `false` by the auto-disable mechanism (REQ-069-003) |

### TenantWebhookDelivery (`tenant_webhook_deliveries` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `TenantWebhookDeliveryStatus` backed enum cast** | pending/delivered/failed |
| `id` | bigint (PK) | Doubles as the idempotency key exposed via `X-Webhook-Delivery-ID` (research.md R4) |

## New Backed Enum

- **`TenantWebhookDeliveryStatus`** — all 3 values, with the standard helper set.

## New Contracts (no schema)

- **`WebhookDispatcherServiceInterface`**:
  - `dispatch(string $eventType, array $payload, int $tenantId): void` (REQ-069-001).
  - `retry(int $deliveryId): void` — manual retry, bypasses the 3-attempt automatic cap.
  - `sendTest(int $webhookId): TenantWebhookDelivery` — sends a synthetic test payload.

## Supporting Service (no schema)

### `SubscriberUrlValidator`

`validate(string $url): void` — resolves the hostname, rejects
private/internal IP ranges, throws a specific exception on failure.
`resolvePinnedIp(string $url): string` — returns the validated IP to
connect to at delivery time (research.md R3).

## State / Lifecycle

`TenantWebhookDelivery.status`: `pending` → `delivered` (2xx response) or
`failed` (non-2xx or timeout, retried up to 3 times via `next_retry_at`,
then permanently `failed` until a manual retry). `TenantWebhook.is_active`:
`true` → `false` (auto-disabled after 3 days of sustained delivery failure,
or manually deactivated by the Tenant Admin) — reactivating requires an
explicit Tenant Admin action.
