# Verifying orders

Use an isolated store with test credentials, a stocked cart and a configured test payment method. Run the examples against its local API base URL. Replace the sample IDs and use the same checkout body and key for the replay. The Invoice module owns checkout.

## REQ-050-001/002 — Checkout, atomicity, idempotency

```bash
curl -X POST "$BASE_URL/api/user/v1/checkout" \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Idempotency-Key: <uuid>" -H "Content-Type: application/json" \
  -d @checkout.json
# Expect 201, one invoice with one child order per seller group, and reserved stock.

# Retry the exact same request (same Idempotency-Key):
curl -X POST "$BASE_URL/api/user/v1/checkout" \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Idempotency-Key: <same-uuid>" -H "Content-Type: application/json" \
  -d @checkout.json
# Expect 200 with the same invoice and child orders and no extra reservation.
```

Build `checkout.json` from the store's selected shipping method and buyer address using the [checkout request rules](../../Modules/Invoice/App/Http/Requests/User/Checkout/CheckoutRequest.php). In a separate cart, deplete a line before checkout. Verify the stock rejection leaves no order or reservation behind. A payment failure that returns an invoice ID occurs after order creation. Retry payment against that invoice.

## REQ-050-003 — Status transitions

```bash
curl -X PUT "$BASE_URL/api/tenant/v1/orders/42/status" \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"status": "delivered"}'
# From "processing" this is not in the allowed-transition set. Expect: 422.
```

```bash
# Vendor attempts to cancel a "processing" order
curl -X PUT "$BASE_URL/api/vendor/v1/orders/42/status" \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: 1" \
  -H "Content-Type: application/json" -H "Accept-Language: ar" \
  -d '{"status": "cancelled"}'
# With the update permission, expect 422 in Arabic and no state change.
# The seller can request cancellation only from pending or confirmed.
```

## REQ-050-004/006 — Vendor scoping and PII redaction

```bash
curl "$BASE_URL/api/vendor/v1/orders/42" -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: only this vendor's own order items are visible; response has no
# "email" or "phone" field anywhere.
```

```bash
curl "$BASE_URL/api/vendor/v1/orders/<order-belonging-to-another-vendor>" \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 404.
```

## Regression check

Use an isolated test database. Run the following command from the backend root.

```bash
php artisan test Modules/Order/Tests/Feature/
```

### Staff requests and private exports

Run `php vendor/bin/phpunit Modules/Order/Tests/Feature/OrderControllerTest.php Modules/Order/Tests/Feature/VendorOrderScopingTest.php`. Check tenant and vendor reads and status commands with a nonnumeric order ID. They must return 404. Verify an invalid address phone returns 422 and a refused correction leaves the previous address and revision intact. Replaying the unchanged command after recovery must create one revision.

Start a private order export with a request key. An insert failure must leave no job or dispatch. A denied lease or processing transition leaves the job queued. A denied completion must remove the unpublished file. The stale processing lease can then be recovered by the existing reconciliation worker.

### Order writes and recovery

Run `php vendor/bin/phpunit Modules/Order/Tests/Feature/OrderStatusTransitionTest.php Modules/Order/Tests/Feature/OrderFulfillmentTest.php` to exercise these rollback boundaries.

- A rejected tender, payment settlement or status change leaves the paid order in review. Its reserved stock is unchanged. Repeating confirmation after recovery consumes the reservation once and writes one status change.
- A paid cancellation must store the refund request in the same transaction. A rejected refund request leaves the order and history unchanged. A wallet retry without its required staff note leaves the review blocked.
- A physical fulfillment stage commits the receipt, status, history and publication together. Replaying the same proof after a rejected write must produce one receipt and one history entry.

## Buyer change requests

Run `php vendor/bin/phpunit Modules/Order/Tests/Feature/BuyerOrderChangeRequestTest.php`. A rejected review write must leave the request pending with no quantity reduction and no reconciliation job. The test uses the database queue so it observes the transaction boundary. Retrying the same revision must link exactly one reduction and enqueue one critical job.
