# Quickstart: Verifying the Payment Implementation

> **Amended 2026-08-03** for the two-gateway-kind scope. Scenarios updated
> to cover manual capture (COD, bank transfer), Paymob webhook, and
> zero-total settlement. The `POST /webhooks/cod` scenario is removed —
> manual gateways have no webhook.

## REQ-051-002 — Checkout binds through Order's port

```bash
curl -X POST /api/user/v1/checkout -H "Authorization: Bearer <user-jwt>" \
  -H "X-Tenant-Id: 1" -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d '{"payment_gateway": "cod", ...}'
# Expect: 201, order created with payment_status: awaiting_confirmation,
# a payment row in awaiting_confirmation, no redirect_url (manual gateway).
```

```bash
curl -X POST /api/user/v1/checkout -H "Authorization: Bearer <user-jwt>" \
  -H "X-Tenant-Id: 1" -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d '{"payment_gateway": "paymob", ...}'
# Expect: 201, order created with payment_status: pending,
# a PaymentIntent + Payment in pending, response includes redirect_url
# pointing to Paymob's hosted payment page.
```

## REQ-051-006 — Manual capture lifecycle

```bash
# COD: direct approval (no proof step)
curl -X POST /api/tenant/v1/payments/{payment}/approve \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 200, payment status: paid, confirmed_by populated, paid_at set,
# OrderConfirmed event fired, order.payment_status: paid.
```

```bash
# Bank transfer: proof upload → approval
curl -X POST /api/user/v1/payments/{payment}/proof \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -F "proof=@/path/to/receipt.jpg"
# Expect: 200, payment status: pending_approval.

curl -X POST /api/tenant/v1/payments/{payment}/approve \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 200, payment status: paid, confirmed_by populated.
```

```bash
# Bank transfer: proof upload → rejection → re-upload
curl -X POST /api/tenant/v1/payments/{payment}/reject \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "X-Tenant-Id: 1" \
  -H "Content-Type: application/json" -d '{"reason": "Illegible receipt"}'
# Expect: 200, payment status: awaiting_confirmation, proof_path cleared.

curl -X POST /api/user/v1/payments/{payment}/proof \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -F "proof=@/path/to/new-receipt.jpg"
# Expect: 200, payment status: pending_approval.
```

```bash
# Attempting to approve an online (paymob) payment via the manual endpoint
curl -X POST /api/tenant/v1/payments/{payment}/approve \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 422, "manual capture is only available for manual gateways" (or similar).
```

## REQ-051-003/004 — Paymob webhook is the sole state-change path for online

```bash
curl -X POST /api/webhooks/payments/paymob \
  -H "X-Signature: <invalid>" -d '{"obj": {"id": "evt_1", ...}}'
# Expect: 403, no state change, no payment_events row written as processed.
```

```bash
curl -X POST /api/webhooks/payments/paymob \
  -H "X-Signature: <valid-hmac>" -d '{"obj": {"id": "evt_1", ...}, "type": "TRANSACTION.SUCCESS", ...}'
# First call: Expect 200, event processed, order confirmed.
curl -X POST /api/webhooks/payments/paymob \
  -H "X-Signature: <valid-hmac>" -d '{"obj": {"id": "evt_1", ...}, "type": "TRANSACTION.SUCCESS", ...}'
# Replay: Expect 200, no-op — no second OrderConfirmed fired (idempotent).
```

## REQ-051-008 — Zero-total settlement

```bash
# Order with grand_total = 0.00 (100% coupon covers everything)
curl -X POST /api/user/v1/checkout -H "Authorization: Bearer <user-jwt>" \
  -H "X-Tenant-Id: 1" -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d '{"payment_gateway": "cod", "coupon_code": "free-everything", ...}'
# Expect: 201, order created with payment_status: paid, a system_credit payment
# of 0.00 in paid status, no PaymentIntent, no redirect_url.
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
