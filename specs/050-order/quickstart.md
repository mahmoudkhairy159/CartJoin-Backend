# Quickstart: Verifying the Order Implementation

## REQ-050-001/002 — Checkout, atomicity, idempotency

```bash
curl -X POST /api/user/v1/checkout \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d '{"shipping_method_id": 5, "billing_address": {...}, "shipping_address": {...}}'
# Expect: 201, one Order created, one InventoryReservation per line.

# Retry the exact same request (same Idempotency-Key):
curl -X POST /api/user/v1/checkout \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Idempotency-Key: <same-uuid>" -H "Content-Type: application/json" \
  -d '{"shipping_method_id": 5, "billing_address": {...}, "shipping_address": {...}}'
# Expect: 200 (not 201), the SAME order returned, no second reservation.
```

```bash
# Cart contains a line whose stock was just depleted by another buyer
curl -X POST /api/user/v1/checkout ...
# Expect: 422, no Order row created, no reservation left dangling.
```

## REQ-050-003 — Status transitions

```bash
curl -X PUT /api/tenant/v1/orders/42 \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"status": "delivered"}'
# From "processing" this is not in the allowed-transition set. Expect: 422.
```

```bash
# Vendor attempts to cancel a "processing" order
curl -X POST /api/vendor/v1/orders/42/cancel -H "Authorization: Bearer <vendor-admin-jwt>"
# Expect: 403 — cancellation past "processing" is Tenant-Admin-only per Clarifications.
```

## REQ-050-004/006 — Vendor scoping and PII redaction

```bash
curl /api/vendor/v1/orders/42 -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: only this vendor's own order items are visible; response has no
# "email" or "phone" field anywhere.
```

```bash
curl /api/vendor/v1/orders/<order-belonging-to-another-vendor> \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 404.
```

## Regression check

```bash
php artisan test Modules/Order/Tests/Feature/
```

## Buyer change requests

Run `php vendor/bin/phpunit Modules/Order/Tests/Feature/BuyerOrderChangeRequestTest.php`. A rejected review write must leave the request pending with no quantity reduction and no reconciliation job. The test uses the database queue so it observes the transaction boundary. Retrying the same revision must link exactly one reduction and enqueue one critical job.
