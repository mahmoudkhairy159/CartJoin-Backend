# Quickstart: Verifying the ShippingProvider Audit Fixes

## REQ-048-001 — Vendor label creation, opt-in gated

```bash
# Provider enabled but vendor_label_purchase_enabled = false (the default)
curl -X POST /api/vendor/v1/shipments/42/labels \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 3"
# Expect: a clear "not permitted" error — not 201.

# Tenant Admin flips the flag on for this provider, then repeat:
curl -X POST /api/vendor/v1/shipments/42/labels \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 3"
# Expect: 201, for a shipment the vendor genuinely owns.

# Same request against a shipment belonging to another vendor
# Expect: 404, not 403 or 422.
```

## REQ-048-002 — Carrier adapter attempted first

```bash
# With a real (non-Manual) carrier binding registered for the tenant's provider:
curl -X POST /api/tenant/v1/shipments/42/labels \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" -d '{}'
# Expect: label_path/tracking_number come from the adapter's response, not
# request input (request body can even be empty).

# With only ManualCarrier configured (today's only driver):
curl -X POST /api/tenant/v1/shipments/42/labels \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"tracking_number": "MANUAL123", "label_path": null}'
# Expect: identical behavior to before this spec — manual fields are used
# as-is, since ManualCarrier's createLabel() signals "not supported."
```

## Regression check

```bash
php artisan test Modules/ShippingProvider/tests/Feature/
```
