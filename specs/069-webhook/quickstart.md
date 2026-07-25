# Quickstart: Verifying the Webhook Implementation

## REQ-069-001 — Signed delivery

```bash
curl -X POST /api/tenant/v1/webhooks -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"url": "https://example.com/hook", "events": ["inventory.low_stock"]}'
# Expect: 201, secret returned once in this response only.

php artisan tinker
>>> app(\Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface::class)
    ->dispatch('inventory.low_stock', ['sku' => 'ABC123', 'on_hand' => 2], $tenantId);
# Expect: a queued delivery POSTs to the registered URL with a valid
# X-Webhook-Signature verifiable using the tenant's own secret copy.
```

## REQ-069-004 — SSRF protection

```bash
curl -X POST /api/tenant/v1/webhooks -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"url": "http://127.0.0.1/admin", "events": ["inventory.low_stock"]}'
# Expect: 422, rejected — private/loopback IP.

curl -X POST /api/tenant/v1/webhooks -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"url": "http://169.254.169.254/latest/meta-data", "events": ["inventory.low_stock"]}'
# Expect: 422, rejected — link-local range (cloud metadata endpoint).
```

## REQ-069-002/003 — Retry and auto-disable

```bash
php artisan tinker
>>> // Simulate 3 consecutive delivery failures for one delivery
>>> // Expect: status stays failed after the 3rd attempt, no 4th automatic retry.

>>> // Simulate continuous failure across every delivery for 3 days (fast-forward test clock)
>>> // Expect: the TenantWebhook's is_active becomes false, tenant admin notified.
```

## REQ-069-005 — Real event wiring

```bash
php artisan test --filter=RealEventWiringTest
# Expect: a genuine Inventory low-stock trigger and a genuine User
# registration each produce a real webhook delivery; other event names
# remain subscribable but never actually fire in this pass.
```

## Regression check

```bash
php artisan test Modules/Webhook/tests/Feature/
php artisan test Modules/Inventory/tests/Feature/
php artisan test Modules/User/tests/Feature/
```
