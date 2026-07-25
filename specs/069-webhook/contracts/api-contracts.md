# API Contract: Webhook Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /webhooks` | `tenantPermission:webhooks.manage` | List / register |
| `GET\|PUT\|DELETE /webhooks/{webhook}` | `tenantPermission:webhooks.manage` | 404 if cross-tenant; URL re-validated (SSRF) on update |
| `POST /webhooks/{webhook}/test` | `tenantPermission:webhooks.manage` | Sends a synthetic test payload |
| `GET /webhooks/{webhook}/deliveries` | `tenantPermission:webhooks.deliveries.view` | Delivery log |
| `POST /webhooks/{webhook}/deliveries/{delivery}/retry` | `tenantPermission:webhooks.deliveries.retry` | Manual retry, bypasses the automatic 3-attempt cap |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /webhooks/deliveries?status=failed` | `permission:webhooks.deliveries.view` | Cross-tenant delivery health |

## User/Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability exists (doc's own "Guards" header never lists
`user-api`); the stray stub is removed. Vendor Admin is explicitly Phase 2
— `vendor-api.php` stays empty.

## Delivery headers (outbound, not an API endpoint)

```
X-Webhook-Event: order.placed
X-Webhook-Delivery-ID: {delivery_id}
X-Webhook-Signature: HMAC-SHA256(secret, payload)
```

## Response shape

`TenantWebhookResource` exposes `url`/`events`/`is_active`/
`last_triggered_at`/`last_status_code` (never the raw `secret` — shown
only once, at creation, per the doc's own risk note). `TenantWebhookDeliveryResource`
exposes `event_type`/`status`/`http_status_code`/`attempt_count`/
`delivered_at`.
