# Quickstart: Validate Outbound Tenant Webhooks

> PHPUnit commands are documented for the owner to run. This implementation does
> not execute tests without separate confirmation.

## Phase 1 rollout

Inspect the target database's webhook migration ledger and table structure before
applying the additive migrations. A target that used the historical hardening
migration needs a separate reconciliation check. Drain queued legacy publication
listeners with the previous release before enabling snapshot publication. Legacy
deliveries with unverified destinations remain visible and cannot be replayed.

Ensure the deployed workers consume the `webhooks` and `maintenance` queues
independently. Verify cURL, worker timeout enforcement, restricted public egress,
and the shared cache locks from the deployed worker environment.

## 1. Create and isolate a subscription

```bash
curl -X POST /api/tenant/v1/webhooks \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"url":"https://receiver.example/webhooks","events":["order.placed"],"is_active":1}'
```

Expect 201 and a generated `secret` in this response only. Re-read the subscription
and confirm the secret is absent. Repeat with another tenant's identifier and expect
404.

## 2. Reject unsafe destinations

Try `http://example.com`, `https://127.0.0.1`,
`https://169.254.169.254`, a URL containing `user:pass@`, port 8443, and a hostname
whose DNS results include a private address. Expect 422 for registration. Delivery
revalidates and pins DNS; it never follows redirects.

## 3. Verify a signed delivery

Create an order for the subscribed tenant. Inspect the queued delivery/received
request and compute:

```text
hash_hmac('sha256', X-Webhook-Timestamp + '.' + exact_request_body, secret)
```

Expect equality with `X-Webhook-Signature`. Change one payload byte and expect a
mismatch. Confirm the v1 envelope and stable UUID.

## 4. Verify retry and replay

Point a subscription at a public endpoint returning 503. Expect one initial attempt
plus five scheduled retries near 1m, 5m, 30m, 2h, and 12h with jitter, then
`exhausted`. The tenant receives an exhaustion alert. Manual replay preserves the
delivery UUID and body, stores a durable command and records its separate result.
Repeat the request with the same optional `Idempotency-Key` to retrieve that
command's result. A failed replay leaves any scheduled automatic retry intact.

## 5. Verify sustained-failure containment

With a controlled clock, maintain uninterrupted automatic failures for three
days, with at least two failures and one in the preceding day. Expect the
subscription to deactivate and tenant administrators to receive one notification.
A success before the threshold clears the window. Admin block prevents tenant
reactivation; unblock does not activate automatically.

## 6. Verify the event catalog

Exercise committed transitions for order, payment, refund, shipment, inventory,
review publication, return approval/refund, and tenant user creation. Confirm only
selected event names produce tenant-scoped, allowlisted payloads.

## Owner-run commands

```bash
php artisan test Modules/Webhook/tests
php artisan test Modules/Order/tests Modules/Payment/tests Modules/Refund/tests
php artisan test Modules/Shipping/tests Modules/Inventory/tests
php artisan test Modules/Review/tests Modules/OrderReturn/tests Modules/User/tests
./vendor/bin/pint --test Modules/Webhook
```

Expected: all Webhook tests and affected producer regressions pass; style check is
clean. Do not run migrations against a shared environment for this quickstart.
