# Webhook Module (Outbound)

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Webhook`
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — needed for tenant third-party integrations (ERP, CRM, accounting)

## Responsibility

Manages tenant-configured outbound webhooks: tenants register HTTP endpoints
and select which business events to receive. When a domain event fires (order
placed, payment confirmed, shipment dispatched, etc.), the system posts a
signed JSON payload to each registered webhook endpoint and tracks delivery
status with retry support.

This is different from **inbound** webhooks (payment/shipping provider callbacks)
which are handled by the Payment and Shipping modules.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `TenantWebhook` | `tenant_webhooks` | `tenant_id`, `url`, `secret` (encrypted), `events` (json array), `is_active`, `last_triggered_at`, `last_status_code` |
| `TenantWebhookDelivery` | `tenant_webhook_deliveries` | `tenant_webhook_id`, `event_type`, `payload` (json), `status` (pending\|delivered\|failed), `http_status_code`, `response_body`, `attempt_count`, `next_retry_at`, `delivered_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `WebhookDispatcherServiceInterface` | `WebhookDispatcherService` |

### Key Service Methods
- `dispatch(string $eventType, array $payload, int $tenantId): void`
- `retry(TenantWebhookDelivery $delivery): void`
- `sendTest(TenantWebhook $webhook): TenantWebhookDelivery`

## Supported Outbound Events

```
order.placed / order.confirmed / order.status_changed / order.cancelled / order.delivered
payment.succeeded / payment.failed / payment.refunded
shipment.dispatched / shipment.delivered / shipment.status_changed
inventory.low_stock
review.published
return.approved / return.refunded
user.registered
```

## Delivery Flow

```
Domain event fires (e.g. OrderPlaced)
  → WebhookDispatcherListener
      → Find active tenant_webhooks WHERE events CONTAINS 'order.placed'
      → Create tenant_webhook_delivery (status=pending) for each webhook
      → Dispatch DeliverWebhookJob (queue: default)

DeliverWebhookJob:
  → POST payload to webhook.url with headers:
      X-Webhook-Event: order.placed
      X-Webhook-Delivery-ID: {delivery_id}
      X-Webhook-Signature: HMAC-SHA256(secret, payload)
  → On 2xx: status=delivered, record response
  → On failure: status=failed, increment attempt_count
  → Retry with exponential backoff (1min, 5min, 30min) — max 3 attempts
  → After 3 failures: notify tenant admin
```

## Payload Signature

HMAC-SHA256 signature in `X-Webhook-Signature` header.
Tenant verifies signature on their end using the shared secret.

## ACL Permission Keys (`config/acl.php`)

```
webhooks.manage
webhooks.deliveries.view
webhooks.deliveries.retry
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/webhooks
GET|PUT|DELETE   /api/tenant/webhooks/{webhook}
POST             /api/tenant/webhooks/{webhook}/test
GET              /api/tenant/webhooks/{webhook}/deliveries
POST             /api/tenant/webhooks/{webhook}/deliveries/{delivery}/retry

// Admin (monitoring cross-tenant)
GET              /api/admin/webhooks/deliveries?status=failed
```

## Database Tables

### `tenant_webhooks`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `url` | varchar | — |
| `secret` | text | nullable; encrypted HMAC secret |
| `events` | json | nullable; subscribed event names |
| `is_active` | tinyint unsigned | default `1` |
| `last_triggered_at` | timestamp | nullable |
| `last_status_code` | smallint unsigned | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, is_active)`

---

### `tenant_webhook_deliveries`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `tenant_webhook_id` | bigint unsigned | FK → tenant_webhooks, cascade |
| `event_type` | varchar | — |
| `payload` | json | nullable |
| `status` | enum(pending, delivered, failed) | default `pending` |
| `http_status_code` | smallint unsigned | nullable |
| `response_body` | text | nullable |
| `attempt_count` | tinyint unsigned | default `0` |
| `next_retry_at` | timestamp | nullable |
| `delivered_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_webhook_id, status)`, `INDEX(status, next_retry_at)`

---

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `RetryFailedWebhookDeliveriesJob` | Every 5 minutes | Retry pending failed deliveries |

## Dependencies

`Core`, `Tenant`, `Notification`

---

## Webhook — Business Feature Brief

### Problem & outcome

Two directions of eventing: inbound gateway/carrier webhooks (Payment/Shipping own their handlers) and **outbound** tenant integrations (notify a tenant's ERP when an order lands). Outcome: outbound webhook subscriptions per tenant with HMAC signing, retries with backoff, delivery logs, and auto-disable on sustained failure.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Subscription CRUD (URL, events, secret rotation), delivery log | Own tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) own-scope subscriptions (their orders/stock) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Global delivery health, abuse blocklist | All tenants |

**MVP stories:** tenant subscribes `order.placed` to their URL — acceptance: payload HMAC-signed with per-subscription secret; retries 5× exponential backoff on non-2xx; 3-day sustained failure auto-disables with notification; deliveries idempotency-keyed so consumer replays are detectable; payloads never include other tenants' data (scoped serializers).

**Marketplace scenarios:** vendor-scope events (Phase 2) filter to dual-scoped payloads (their sub-orders only).

**KPIs / risks / open decisions:** delivery success rate, p95 latency, disabled-subscription count. Risks: SSRF via subscriber URLs (block private IP ranges, resolve-then-connect pinning), secret leakage (show once, hash at rest), thundering retries (jitter). Open: event catalog for v1 (orders, payments, stock?); payload versioning strategy.
