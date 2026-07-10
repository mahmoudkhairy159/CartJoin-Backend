# Quickstart: Verifying the Payment Implementation

## REQ-051-002 — Checkout binds through Order's port

```bash
curl -X POST /api/user/v1/checkout -H "Authorization: Bearer <user-jwt>" \
  -H "X-Tenant-Id: 1" -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d '{"payment_gateway": "cod", ...}'
# Expect: 201, order created with payment_status reflecting COD's immediate
# "succeeded" result — no FeatureUnavailableException fallback anymore.
```

## REQ-051-003/004 — Webhook is the sole state-change path

```bash
curl -X POST /webhooks/cod \
  -H "X-Signature: <invalid>" -d '{"event": "payment.succeeded", ...}'
# Expect: 400/403, no state change, no payment_events row written as processed.
```

```bash
curl -X POST /webhooks/cod -H "X-Signature: <valid>" -d '{"provider_event_id": "evt_1", ...}'
# First call: Expect 200, event processed, order confirmed.
curl -X POST /webhooks/cod -H "X-Signature: <valid>" -d '{"provider_event_id": "evt_1", ...}'
# Replay: Expect 200, no-op — no second OrderConfirmed fired.
```

## REQ-051-001 — Credentials never exposed

```bash
curl /api/tenant/v1/payment-gateways -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: response never contains a "config" or decrypted credential field.
```

## REQ-051-005 — Currency mismatch blocked

```bash
# Order currency doesn't match the tenant's active gateway currency
curl -X POST /api/user/v1/checkout ...
# Expect: a clear pre-provider-call error, not a runtime gateway exception.
```

## Regression check

```bash
php artisan test Modules/Payment/tests/Feature/
php artisan test Modules/Order/tests/Feature/CheckoutServiceTest.php
# Confirm Order's own checkout tests still pass once Payment's concrete
# binding replaces the FeatureUnavailableException fallback path.
```
