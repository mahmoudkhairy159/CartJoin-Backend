# API Contract: Outbound Tenant Webhooks

All controller responses use `{data, success, statusCode, message}`. Validation uses
the project 422 error envelope. Wrong-tenant nested or top-level IDs return 404.

## Tenant surface — `api/tenant/v1`

| Method and route | Permission | Outcome |
|---|---|---|
| `GET /webhooks` | `webhooks.show` | Paginated owned subscriptions |
| `POST /webhooks` | `webhooks.create` | Create; returns generated secret once |
| `GET /webhooks/{webhook}` | `webhooks.show` | Owned detail, secret omitted |
| `PUT /webhooks/{webhook}` | `webhooks.update` | Update URL/events/active state |
| `DELETE /webhooks/{webhook}` | `webhooks.destroy` | Delete owned subscription/deliveries |
| `POST /webhooks/{webhook}/rotate-secret` | `webhooks.update` | New secret returned once |
| `POST /webhooks/{webhook}/test` | `webhooks.test` | Queue a `webhook.test` delivery |
| `GET /webhooks/{webhook}/deliveries` | `webhook-deliveries.show` | Owned delivery history |
| `GET /webhooks/{webhook}/deliveries/{delivery}` | `webhook-deliveries.show` | Delivery and attempt history |
| `POST /webhooks/{webhook}/deliveries/{delivery}/retry` | `webhook-deliveries.retry` | Manual replay of stable payload/ID |

Create body:

```json
{
  "url": "https://integrator.example/webhooks",
  "events": ["order.placed", "inventory.low_stock"],
  "is_active": 1
}
```

Create/rotate response data includes `secret` exactly once. All other Webhook
resources explicitly omit it. Client-supplied `tenant_id`, block fields, failure
fields, and delivery state are prohibited.

## Admin surface — `api/admin/v1`

| Method and route | Permission | Outcome |
|---|---|---|
| `GET /webhooks` | `webhook-deliveries.show` | Cross-tenant subscription health |
| `GET /webhooks/deliveries` | `webhook-deliveries.show` | Cross-tenant delivery health |
| `GET /webhooks/{webhook}/deliveries/{delivery}` | `webhook-deliveries.show` | Delivery and attempt diagnostics |
| `POST /webhooks/{webhook}/block` | `webhooks.block` | Block with required reason |
| `POST /webhooks/{webhook}/unblock` | `webhooks.unblock` | Remove block; does not auto-activate |

Block body:

```json
{ "reason": "Endpoint is causing abusive traffic" }
```

## No User or Vendor surface

`routes/user-api.php` and `routes/vendor-api.php` contain no routes. Vendor Admin
subscriptions remain a Phase 2 feature requiring dual tenant/vendor payload scope.

## Outbound HTTP contract

```text
POST https://subscriber.example/webhooks
Content-Type: application/json
User-Agent: Wardlin-Webhooks/1
X-Webhook-Event: order.placed
X-Webhook-Delivery-ID: <uuid>
X-Webhook-Timestamp: <unix-seconds>
X-Webhook-Signature: <hex HMAC-SHA256(timestamp + "." + exact-body, secret)>
```

V1 body:

```json
{
  "id": "<same delivery uuid>",
  "event": "order.placed",
  "schema_version": 1,
  "occurred_at": "2026-08-06T12:34:56Z",
  "data": {}
}
```

Retries and manual replays preserve the UUID, timestamp, and exact body. Redirects
are not followed. A 2xx response succeeds; every other result fails.
